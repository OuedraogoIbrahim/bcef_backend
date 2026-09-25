<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * AuthController (Client) — Authentification des clients
 *
 * Contrairement aux fournisseurs, les clients peuvent s'inscrire eux-mêmes.
 * Leur compte est créé en statut is_active = true mais sans accès
 * aux coordonnées des fournisseurs tant que has_lifetime_access = false.
 */
class AuthController extends Controller
{
    /**
     * Inscription d'un nouveau client.
     * Crée le compte avec le rôle "client" et is_active = true.
     *
     * POST /v1/client/auth/register
     */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['required', 'string', 'max:100'],
            'email'      => ['required', 'email', 'unique:users,email'],
            'phone'      => ['required', 'string', 'unique:users,phone'],
            'password'   => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $clientRole = Role::where('slug', 'client')->first();

        if (! $clientRole) {
            return response()->json(['message' => 'Configuration du système incorrecte. Contactez l\'administrateur.'], 500);
        }

        $user = User::create([
            'first_name'       => $data['first_name'],
            'last_name'        => $data['last_name'],
            'email'            => $data['email'],
            'phone'            => $data['phone'],
            'password'         => Hash::make($data['password']),
            'is_active'        => true,
            'has_lifetime_access' => false,
        ]);

        $user->roles()->attach($clientRole->id);

        // Émettre un token immédiatement après l'inscription
        $token = $user->createToken('client-token')->plainTextToken;

        AuditLog::record(
            'auth.client_registered',
            "Nouveau client inscrit : {$user->first_name} {$user->last_name} ({$user->email}).",
            $user
        );

        return response()->json([
            'message' => 'Compte créé avec succès. Activez votre accès pour contacter les fournisseurs.',
            'token'   => $token,
            'user'    => [
                'id'                  => $user->id,
                'first_name'          => $user->first_name,
                'last_name'           => $user->last_name,
                'email'               => $user->email,
                'phone'               => $user->phone,
                'has_lifetime_access' => $user->has_lifetime_access,
            ],
        ], 201);
    }

    /**
     * Connexion d'un client existant.
     *
     * POST /v1/client/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! auth()->attempt($request->only('email', 'password'))) {
            return response()->json([
                'message' => 'Identifiants incorrects.',
                'code'    => ApiErrorCode::INVALID_CREDENTIALS,
            ], 401);
        }

        $user = auth()->user();

        if (! $user->is_active) {
            auth()->logout();
            return response()->json([
                'message' => ApiErrorCode::ACCOUNT_DEACTIVATED_MESSAGE,
                'code'    => ApiErrorCode::ACCOUNT_DEACTIVATED,
            ], 403);
        }

        // Vérifier que c'est bien un client
        if (! $user->roles()->where('slug', 'client')->exists()) {
            auth()->logout();
            return response()->json([
                'message' => 'Cet espace est réservé aux clients.',
                'code'    => ApiErrorCode::WRONG_SPACE,
            ], 403);
        }

        $user->tokens()->where('name', 'client-token')->delete();
        $token = $user->createToken('client-token')->plainTextToken;

        return response()->json([
            'message' => 'Connexion réussie.',
            'token'   => $token,
            'user'    => [
                'id'                  => $user->id,
                'first_name'          => $user->first_name,
                'last_name'           => $user->last_name,
                'email'               => $user->email,
                'phone'               => $user->phone,
                'has_lifetime_access' => $user->has_lifetime_access,
                'roles'               => $user->roles->pluck('slug'),
            ],
        ]);
    }

    /**
     * Déconnexion.
     *
     * POST /v1/client/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    /**
     * Profil complet du client connecté.
     *
     * GET /v1/client/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadCount('payments');

        return response()->json([
            'data' => [
                'id'                  => $user->id,
                'first_name'          => $user->first_name,
                'last_name'           => $user->last_name,
                'email'               => $user->email,
                'phone'               => $user->phone,
                'is_active'           => (bool) $user->is_active,
                'has_lifetime_access' => $user->has_lifetime_access,
                'is_identity_verified'=> $user->is_identity_verified,
                'payments_count'      => $user->payments_count,
            ],
        ]);
    }

    /**
     * Changer son mot de passe.
     *
     * PUT /v1/client/auth/change-password
     */
    public function changePassword(Request $request): JsonResponse
    {
        // Tolérer à la fois 'new_password' et 'password' envoyés par le client
        $newPassword = $request->input('new_password') ?? $request->input('password');
        $confirmation = $request->input('new_password_confirmation') ?? $request->input('password_confirmation');

        $request->merge([
            'new_password'              => $newPassword,
            'new_password_confirmation' => $confirmation,
        ]);

        $request->validate([
            'current_password' => ['required', 'string'],
            'new_password'     => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.required' => 'Le mot de passe actuel est obligatoire.',
            'new_password.required'     => 'Le nouveau mot de passe est obligatoire.',
            'new_password.confirmed'    => 'La confirmation du mot de passe ne correspond pas.',
        ]);

        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            return response()->json(['message' => 'Le mot de passe actuel est incorrect.'], 422);
        }

        $user->update(['password' => Hash::make($request->new_password)]);
        $user->tokens()->where('id', '!=', $request->user()->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Mot de passe modifié avec succès.']);
    }
}
