<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\ApiErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * AuthController (Provider) — Authentification des fournisseurs
 *
 * Le compte est créé par l'admin. Le fournisseur reçoit ses identifiants
 * et se connecte ici pour accéder à son espace.
 */
class AuthController extends Controller
{
    /**
     * Connexion du fournisseur et émission d'un token Sanctum.
     *
     * POST /v1/provider/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! auth()->attempt($credentials)) {
            return response()->json([
                'message' => 'Identifiants incorrects.',
                'code'    => ApiErrorCode::INVALID_CREDENTIALS,
            ], 401);
        }

        $user = auth()->user();

        // Vérifier que le compte est actif
        if (! $user->is_active) {
            auth()->logout();
            return response()->json([
                'message' => ApiErrorCode::ACCOUNT_DEACTIVATED_MESSAGE,
                'code'    => ApiErrorCode::ACCOUNT_DEACTIVATED,
            ], 403);
        }

        // Vérifier que l'utilisateur est bien un fournisseur
        $providerSlugs = ['vehicle_seller', 'appliance_seller', 'transporter'];
        $isProvider = $user->roles()->whereIn('slug', $providerSlugs)->exists();

        if (! $isProvider) {
            auth()->logout();
            return response()->json([
                'message' => 'Cet espace est réservé aux fournisseurs.',
                'code'    => ApiErrorCode::WRONG_SPACE,
            ], 403);
        }

        // Révoquer les anciens tokens et créer un nouveau
        $user->tokens()->where('name', 'provider-token')->delete();
        $token = $user->createToken('provider-token')->plainTextToken;

        AuditLog::record(
            'auth.provider_login',
            "Fournisseur {$user->first_name} {$user->last_name} connecté.",
            $user
        );

        return response()->json([
            'message' => 'Connexion réussie.',
            'token'   => $token,
            'user'    => [
                'id'                   => $user->id,
                'first_name'           => $user->first_name,
                'last_name'            => $user->last_name,
                'email'                => $user->email,
                'phone'                => $user->phone,
                'is_identity_verified' => $user->is_identity_verified,
                'roles'                => $user->roles->pluck('slug'),
            ],
        ]);
    }

    /**
     * Déconnexion et révocation du token courant.
     *
     * POST /v1/provider/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    /**
     * Retourner le profil complet du fournisseur connecté.
     * Inclut la société, le KYC, les stats d'annonces.
     *
     * GET /v1/provider/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'company',
            'roles',
            'latestIdentityDocument',
        ]);

        $user->loadCount('listings', 'payments');

        return response()->json(['data' => $user]);
    }

    /**
     * Changer son propre mot de passe.
     *
     * PUT /v1/provider/auth/change-password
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

        // Révoquer tous les autres tokens pour sécurité
        $user->tokens()->where('id', '!=', $request->user()->currentAccessToken()->id)->delete();

        AuditLog::record('auth.password_changed', "Fournisseur {$user->first_name} {$user->last_name} a changé son mot de passe.", $user);

        return response()->json(['message' => 'Mot de passe modifié avec succès.']);
    }
}
