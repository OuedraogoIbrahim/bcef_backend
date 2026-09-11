<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\LoginRequest;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        $credentials = $request->only('email', 'password');

        if (! auth()->attempt($credentials)) {
            return response()->json([
                'message' => 'Identifiants incorrects.',
            ], 401);
        }

        $user = auth()->user();

        // Vérifier que le compte est actif
        if (! $user->is_active) {
            auth()->logout();
            return response()->json([
                'message' => 'Votre compte est désactivé. Contactez l\'administrateur.',
            ], 403);
        }

        // Vérifier que l'utilisateur a bien le rôle admin
        $isAdmin = $user->roles()->where('slug', 'admin')->exists();
        if (! $isAdmin) {
            auth()->logout();
            return response()->json([
                'message' => 'Accès réservé aux administrateurs.',
            ], 403);
        }

        // Révoquer les anciens tokens et créer un nouveau
        $user->tokens()->delete();
        $token = $user->createToken('admin-token')->plainTextToken;

        AuditLog::record(
            action: 'auth.login',
            description: "L'administrateur {$user->first_name} {$user->last_name} s'est connecté.",
            auditable: $user
        );

        return response()->json([
            'message' => 'Connexion réussie.',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('slug'),
            ],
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
            description: "L'administrateur {$user->first_name} {$user->last_name} s'est déconnecté.",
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
