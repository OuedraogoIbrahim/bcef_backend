<?php

namespace App\Http\Middleware;

use App\Support\ApiErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware RBAC : Vérifie que l'utilisateur authentifié
 * possède au moins une des permissions requises.
 *
 * Usage dans les routes :
 *   ->middleware('permission:manage_settings')
 *   ->middleware('permission:validate_listings,publish_rental') // l'une ou l'autre
 *
 * Le rôle 'admin' bénéficie de toutes les permissions implicitement.
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Authentification requise.',
                'code'    => ApiErrorCode::UNAUTHENTICATED,
            ], 401);
        }

        // Compte désactivé
        if (! $user->is_active && ! EnsureAccountIsActive::allowsDeactivated($request)) {
            return response()->json([
                'message' => ApiErrorCode::ACCOUNT_DEACTIVATED_MESSAGE,
                'code'    => ApiErrorCode::ACCOUNT_DEACTIVATED,
            ], 403);
        }

        // L'administrateur général possède un accès complet
        if ($user->hasRole('admin')) {
            return $next($request);
        }

        // Vérifier si l'utilisateur possède au moins une des permissions demandées
        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => "Accès refusé. Vous n'avez pas la permission nécessaire pour effectuer cette action.",
            'code'    => ApiErrorCode::FORBIDDEN_ROLE,
        ], 403);
    }
}
