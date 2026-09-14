<?php

use App\Http\Controllers\Client\AuthController;
use App\Http\Controllers\Client\DriverController;
use App\Http\Controllers\Client\ListingController;
use App\Http\Controllers\Client\PaymentController;
use App\Http\Controllers\Client\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes Client — BCEF / Seatle Expertise API
|--------------------------------------------------------------------------
| Préfixe : /v1/client  (défini dans bootstrap/app.php)
| Authentification : Laravel Sanctum (auth:sanctum)
|
| Trois niveaux d'accès :
|   - Ouvert     : inscription, connexion, paramètres d'habillage de la plateforme
|   - Authentifié : catalogue, catégories et chauffeurs — tous espaces confondus
|   - Client      : profil, paiements, activation de l'accès à vie
*/

// ============================================================
// SECTION 1 : ROUTES OUVERTES (sans authentification)
// ============================================================

// --- Authentification ---
Route::prefix('auth')->name('auth.')->group(function () {
    // Inscription par le client lui-même
    Route::post('register', [AuthController::class, 'register'])->name('register');
    // Connexion, retourne un token Sanctum
    Route::post('login', [AuthController::class, 'login'])->name('login');
});

// --- Paramètres publics (nom de la plateforme, logo, contacts support) ---
// Seule donnée ouverte : les écrans de connexion s'en habillent avant qu'un
// token n'existe.
Route::get('settings', [\App\Http\Controllers\Client\SettingController::class, 'index'])->name('settings.index');

// ============================================================
// SECTION 2 : CATALOGUE & CHAUFFEURS — réservé aux comptes authentifiés
// ============================================================
// Aucune consultation anonyme : il faut un compte pour parcourir les annonces.
// Ouvert aux trois espaces (un fournisseur ou un administrateur connecté peut
// naviguer dans le catalogue) — d'où l'absence de contrainte de rôle ici. Le
// masquage des coordonnées reste piloté par `has_lifetime_access` dans les
// contrôleurs.
Route::middleware('auth:sanctum')->group(function () {

    // --- Catalogue ---
    Route::prefix('listings')->name('listings.')->group(function () {
        // Parcourir les annonces publiées (filtre : catégorie, type, prix, recherche)
        Route::get('/', [ListingController::class, 'index'])->name('index');
        // Détail d'une annonce publiée
        Route::get('{listing}', [ListingController::class, 'show'])->name('show');
    });

    // --- Catégories (pour alimenter les filtres du front) ---
    Route::get('categories', [\App\Http\Controllers\Client\CategoryController::class, 'index'])->name('categories.index');

    // --- Chauffeurs (page /chauffeurs : liste filtrable) ---
    // Vue réduite du vivier : `internal_notes` n'est jamais servi et le
    // téléphone est masqué sans accès à vie. La gestion reste sur
    // /v1/admin/drivers.
    Route::get('drivers', [DriverController::class, 'index'])->name('drivers.index');
});

// ============================================================
// SECTION 3 : ROUTES PROTÉGÉES — Sanctum + rôle client
// ============================================================
Route::middleware(['auth:sanctum', 'role:client'])->group(function () {

    // ----------------------------------------------------------
    // AUTH — Routes protégées
    // ----------------------------------------------------------
    Route::prefix('auth')->name('auth.')->group(function () {
        // Déconnexion
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        // Profil complet du client connecté
        Route::get('me', [AuthController::class, 'me'])->name('me');
        // Changer son mot de passe
        Route::put('change-password', [AuthController::class, 'changePassword'])->name('change-password');
    });

    // ----------------------------------------------------------
    // SECTION 4 : PROFIL CLIENT
    // ----------------------------------------------------------
    Route::prefix('profile')->name('profile.')->group(function () {
        // Modifier ses informations personnelles (nom, prénom, téléphone)
        Route::put('/', [ProfileController::class, 'update'])->name('update');
        // Uploader sa photo de profil (endpoint séparé)
        Route::post('avatar', [ProfileController::class, 'uploadAvatar'])->name('upload-avatar');
    });

    // ----------------------------------------------------------
    // SECTION 5 : PAIEMENTS — Activation du compte
    // ----------------------------------------------------------
    // Un client doit payer un accès à vie pour contacter les fournisseurs
    Route::prefix('payments')->name('payments.')->group(function () {
        // Historique de ses paiements
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        // Détail d'un paiement
        Route::get('{payment}', [PaymentController::class, 'show'])->name('show');
        // Initier le paiement d'activation de compte (accès à vie)
        // Selon payment_gateway_active :
        //   → true  : mode gateway (numéro + OTP)
        //   → false : retourne les instructions de paiement manuel
        Route::post('activate', [PaymentController::class, 'activateAccount'])->name('activate-account');
        // Valider le paiement automatique Orange Money (numéro + OTP)
        Route::post('gateway-activate', [PaymentController::class, 'gatewayActivate'])->name('gateway-activate');
    });
});
