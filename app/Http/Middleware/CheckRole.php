<?php

namespace App\Http\Middleware;

use App\Support\ApiErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware RBAC : Vérifie que l'utilisateur authentifié
 * possède le(s) rôle(s) requis via la table role_user.
 *
 * Usage dans les routes :
 *   ->middleware('role:admin')
 *   ->middleware('role:admin,vehicle_seller')  // l'un ou l'autre
 *
 * Chaque refus porte un `code` distinct : le front-end doit pouvoir distinguer
 * un rôle insuffisant (page « accès refusé ») d'un compte désactivé (écran de
 * compte suspendu).
 */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Authentification requise.',
                'code'    => ApiErrorCode::UNAUTHENTICATED,
            ], 401);
        }

        // Filet de sécurité : EnsureAccountIsActive couvre déjà tout le groupe
        // `api`, mais une route montée hors de ce groupe resterait protégée.
        // Mêmes exemptions que lui — la déconnexion passe par ici (`role:client`)
        // et doit rester possible pour un compte désactivé.
        if (! $user->is_active && ! EnsureAccountIsActive::allowsDeactivated($request)) {
            return response()->json([
                'message' => ApiErrorCode::ACCOUNT_DEACTIVATED_MESSAGE,
                'code'    => ApiErrorCode::ACCOUNT_DEACTIVATED,
            ], 403);
        }

        $userRoleSlugs = $user->roles()->pluck('slug')->toArray();

        foreach ($roles as $role) {
            if (in_array($role, $userRoleSlugs, true)) {
                return $next($request);
            }

            // L'accès 'admin' englobe le rôle administrateur ainsi que les rôles non-système (personnalisés)
            if ($role === 'admin' && $user->hasAdminAccess()) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => 'Accès refusé. Vous n\'avez pas les droits nécessaires.',
            'code'    => ApiErrorCode::FORBIDDEN_ROLE,
        ], 403);
    }
}
