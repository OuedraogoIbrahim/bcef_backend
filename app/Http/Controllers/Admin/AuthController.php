<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\ApiErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * AuthController — Gestion de l'authentification des administrateurs
 *
 * Utilise Laravel Sanctum pour la gestion des tokens API.
 */
class AuthController extends Controller
{
    /**
     * Connecter un administrateur et retourner un token Sanctum.
     *
     * POST /v1/admin/auth/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        // Vérification manuelle des credentials — sans passer par le guard web (session)
        // car on utilise Sanctum avec Bearer tokens uniquement.
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Identifiants incorrects.',
                'code' => ApiErrorCode::INVALID_CREDENTIALS,
            ], 401);
        }

        // Vérifier que le compte est actif
        if (! $user->is_active) {
            return response()->json([
                'message' => ApiErrorCode::ACCOUNT_DEACTIVATED_MESSAGE,
                'code' => ApiErrorCode::ACCOUNT_DEACTIVATED,
            ], 403);
        }

        // Vérifier que l'utilisateur a bien le rôle admin ou un rôle non-système (personnalisé)
        if (! $user->hasAdminAccess()) {
            return response()->json([
                'message' => 'Accès réservé aux administrateurs et au personnel autorisé.',
                'code' => ApiErrorCode::WRONG_SPACE,
            ], 403);
        }

        // Révoquer les anciens tokens et créer un nouveau
        $user->tokens()->delete();
        $token = $user->createToken('admin-token')->plainTextToken;

        AuditLog::record(
            action: 'auth.login',
            description: "Connexion à l'espace administration de {$user->first_name} {$user->last_name}.",
            auditable: $user
        );

        $user->load(['roles.permissions', 'company']);

        return response()->json([
            'message' => 'Connexion réussie.',
            'token' => $token,
            'user' => $user,
        ]);
    }

    /**
     * Déconnecter l'administrateur et révoquer le token courant.
     *
     * POST /v1/admin/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        AuditLog::record(
            action: 'auth.logout',
            description: "Déconnexion de l'espace administration de {$user->first_name} {$user->last_name}.",
            auditable: $user
        );

        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Déconnexion réussie.',
        ]);
    }

    /**
     * Retourner le profil de l'administrateur connecté.
     *
     * GET /v1/admin/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles.permissions', 'company']);

        return response()->json([
            'data' => $user,
        ]);
    }
}
