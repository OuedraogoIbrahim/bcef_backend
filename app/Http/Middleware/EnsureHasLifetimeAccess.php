<?php

namespace App\Http\Middleware;

use App\Support\ApiErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware d'accès au catalogue et aux annonces.
 *
 * Pour les utilisateurs ayant le rôle 'client', le règlement de l'accès à vie
 * (has_lifetime_access) est obligatoire pour consulter le catalogue, les annonces
 * et les chauffeurs.
 * Les administrateurs et fournisseurs disposent d'un accès d'office.
 */
class EnsureHasLifetimeAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum') ?? $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Authentification requise.',
                'code'    => ApiErrorCode::UNAUTHENTICATED,
            ], 401);
        }

        // Les administrateurs et fournisseurs ont accès d'office
        if ($user->hasAdminAccess() || $user->hasRole(['admin', 'vehicle_seller', 'appliance_seller', 'transporter'])) {
            return $next($request);
        }

        // Pour les clients, l'accès à vie est requis
        if (! $user->has_lifetime_access) {
            return response()->json([
                'message' => 'Vous devez activer votre accès à vie pour accéder au catalogue et aux annonces.',
                'code'    => ApiErrorCode::LIFETIME_ACCESS_REQUIRED,
            ], 403);
        }

        return $next($request);
    }
}
