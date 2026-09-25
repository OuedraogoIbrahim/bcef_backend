<?php

use App\Support\ApiErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Chargement des routes Admin sur le préfixe /v1/admin
            Route::middleware('api')
                ->prefix('v1/admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // Chargement des routes Fournisseur sur le préfixe /v1/provider
            Route::middleware('api')
                ->prefix('v1/provider')
                ->name('provider.')
                ->group(base_path('routes/provider.php'));

            // Chargement des routes Client sur le préfixe /v1/client
            Route::middleware('api')
                ->prefix('v1/client')
                ->name('client.')
                ->group(base_path('routes/client.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Verrou global : un compte désactivé perd l'accès aux données dès la
        // requête suivante, même muni d'un token émis avant sa désactivation.
        $middleware->api(append: [
            \App\Http\Middleware\EnsureAccountIsActive::class,
        ]);

        // Alias des middlewares utilisables dans les routes
        $middleware->alias([
            'role'            => \App\Http\Middleware\CheckRole::class,
            'permission'      => \App\Http\Middleware\CheckPermission::class,
            'active'          => \App\Http\Middleware\EnsureAccountIsActive::class,
            'lifetime_access' => \App\Http\Middleware\EnsureHasLifetimeAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('v1/*') || $request->expectsJson(),
        );

        // Uniformise le 401 de `auth:sanctum` avec les autres refus de l'API :
        // le front-end s'appuie sur le champ `code`, pas sur le seul statut.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->is('v1/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'Authentification requise.',
                'code'    => ApiErrorCode::UNAUTHENTICATED,
            ], 401);
        });
    })->create();

