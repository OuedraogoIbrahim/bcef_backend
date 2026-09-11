<?php

use App\Http\Controllers\Client\AuthController;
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
| Deux types de routes :
|   - Publiques  : Inscription, Connexion, Navigation du catalogue
|   - Protégées : Profil, Paiements, Activation de compte
*/

// ============================================================
// SECTION 1 : ROUTES PUBLIQUES (sans authentification)
// ============================================================

// --- Authentification ---
Route::prefix('auth')->name('auth.')->group(function () {
    // Inscription par le client lui-même
    Route::post('register', [AuthController::class, 'register'])->name('register');
    // Connexion, retourne un token Sanctum
    Route::post('login', [AuthController::class, 'login'])->name('login');
});

// --- Catalogue public (visible sans compte) ---
Route::prefix('listings')->name('listings.')->group(function () {
    // Parcourir les annonces publiées (filtre : catégorie, type, prix, recherche)
    Route::get('/', [ListingController::class, 'index'])->name('index');
    // Détail d'une annonce publiée
    Route::get('{listing}', [ListingController::class, 'show'])->name('show');
});

// --- Catégories publiques (pour alimenter les filtres du front) ---
Route::get('categories', [\App\Http\Controllers\Client\CategoryController::class, 'index'])->name('categories.index');

// --- Paramètres publics (nom de la plateforme, logo, contacts support) ---
Route::get('settings', [\App\Http\Controllers\Client\SettingController::class, 'index'])->name('settings.index');

// ============================================================
// SECTION 2 : ROUTES PROTÉGÉES — Sanctum + rôle client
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
    // SECTION 3 : PROFIL CLIENT
    // ----------------------------------------------------------
    Route::prefix('profile')->name('profile.')->group(function () {
        // Modifier ses informations personnelles (nom, prénom, téléphone)
        Route::put('/', [ProfileController::class, 'update'])->name('update');
        // Uploader sa photo de profil (endpoint séparé)
        Route::post('avatar', [ProfileController::class, 'uploadAvatar'])->name('upload-avatar');
    });

    // ----------------------------------------------------------
    // SECTION 4 : PAIEMENTS — Activation du compte
    // ----------------------------------------------------------
    // Un client doit payer un accès à vie pour contacter les fournisseurs
    Route::prefix('payments')->name('payments.')->group(function () {
        // Historique de ses paiements
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        // Détail d'un paiement
        Route::get('{payment}', [PaymentController::class, 'show'])->name('show');
        // Initier le paiement d'activation de compte (accès à vie)
        // Selon payment_gateway_active :
        //   → true  : retourne un payment_url Orange Money
        //   → false : retourne les instructions de paiement manuel
        Route::post('activate', [PaymentController::class, 'activateAccount'])->name('activate-account');
    });
});
