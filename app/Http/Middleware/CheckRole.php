<?php

namespace App\Http\Middleware;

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
 */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return response()->json([
                'message' => 'Compte inactif ou non authentifié.',
            ], 403);
        }

        $userRoleSlugs = $user->roles()->pluck('slug')->toArray();

        foreach ($roles as $role) {
            if (in_array($role, $userRoleSlugs)) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => 'Accès refusé. Vous n\'avez pas les droits nécessaires.',
        ], 403);
    }
}
