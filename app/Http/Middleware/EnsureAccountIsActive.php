<?php

namespace App\Http\Middleware;

use App\Support\ApiErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verrou de compte désactivé.
 *
 * Enregistré sur l'ensemble du groupe `api` : dès qu'une requête porte le token
 * d'un compte dont `is_active` est faux, l'accès aux données est refusé — même
 * si la personne était déjà connectée au moment de la désactivation, puisque le
 * contrôle a lieu à chaque requête et non à la seule émission du token.
 *
 * Le token n'est volontairement pas révoqué : le front-end reconnaît le code
 * `ACCOUNT_DEACTIVATED`, affiche son écran dédié plutôt qu'une redirection
 * anonyme vers le login, et une réactivation par l'admin rend la session
 * immédiatement utilisable.
 *
 * Une requête anonyme traverse le middleware sans contrôle : protéger les
 * routes reste le rôle de `auth:sanctum`.
 */
class EnsureAccountIsActive
{
    /**
     * Routes que même un compte désactivé peut atteindre.
     *
     * - la déconnexion, pour que le token soit révoqué et que le navigateur
     *   reparte d'une session propre ;
     * - les paramètres de la plateforme, qui alimentent l'écran de compte
     *   suspendu avec les coordonnées du support — donnée par ailleurs ouverte
     *   aux requêtes anonymes, l'exemption n'accorde donc aucun privilège.
     *
     * @var list<string>
     */
    private const ALLOWED_ROUTES = [
        '*.auth.logout',
        'client.settings.index',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if ($user && ! $user->is_active && ! self::allowsDeactivated($request)) {
            return response()->json([
                'message' => ApiErrorCode::ACCOUNT_DEACTIVATED_MESSAGE,
                'code'    => ApiErrorCode::ACCOUNT_DEACTIVATED,
            ], 403);
        }

        return $next($request);
    }

    /**
     * La route visée reste-t-elle ouverte à un compte désactivé ?
     *
     * Exposé pour que `CheckRole` — qui s'exécute après ce middleware et porte
     * son propre filet de sécurité — applique exactement les mêmes exemptions :
     * la déconnexion étant montée sous `role:client`, une divergence entre les
     * deux listes enfermerait la personne dans sa session.
     */
    public static function allowsDeactivated(Request $request): bool
    {
        return $request->routeIs(...self::ALLOWED_ROUTES);
    }
}
