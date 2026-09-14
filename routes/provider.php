<?php

use App\Http\Controllers\Provider\AuthController;
use App\Http\Controllers\Provider\CategoryController;
use App\Http\Controllers\Provider\CompanyController;
use App\Http\Controllers\Provider\DocumentAssignmentController;
use App\Http\Controllers\Provider\IdentityDocumentController;
use App\Http\Controllers\Provider\ListingController;
use App\Http\Controllers\Provider\PaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes Fournisseur — BCEF / Seatle Expertise API
|--------------------------------------------------------------------------
| Préfixe : /v1/provider  (défini dans bootstrap/app.php)
| Authentification : Laravel Sanctum (auth:sanctum)
| RBAC : middleware('role:vehicle_seller,appliance_seller,transporter')
|
| Note : Le compte est créé par l'Admin. Le fournisseur reçoit ses identifiants
| et se connecte ici pour compléter son profil et gérer ses annonces.
*/

// ============================================================
// SECTION 1 : AUTHENTIFICATION (routes publiques)
// ============================================================
Route::prefix('auth')->name('auth.')->group(function () {
    // Connexion fournisseur — retourne un token Sanctum
    Route::post('login', [AuthController::class, 'login'])->name('login');
});

// ============================================================
// SECTIONS PROTÉGÉES — Sanctum + RBAC Fournisseur
// ============================================================
Route::middleware([
    'auth:sanctum',
    'role:vehicle_seller,appliance_seller,transporter',
])->group(function () {

    // ----------------------------------------------------------
    // AUTH — Routes protégées
    // ----------------------------------------------------------
    Route::prefix('auth')->name('auth.')->group(function () {
        // Déconnexion et révocation du token courant
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        // Profil complet du fournisseur connecté
        Route::get('me', [AuthController::class, 'me'])->name('me');
        // Changer son propre mot de passe
        Route::put('change-password', [AuthController::class, 'changePassword'])->name('change-password');
    });

    // ----------------------------------------------------------
    // SECTION 2 : KYC — PIÈCE D'IDENTITÉ
    // ----------------------------------------------------------
    // Le fournisseur soumet sa pièce d'identité après la création de son compte
    Route::prefix('kyc')->name('kyc.')->group(function () {
        // Voir son KYC actuel et son statut (pending, approved, rejected)
        Route::get('/', [IdentityDocumentController::class, 'show'])->name('show');
        // Déclarer la pièce d'identité (type : cnib, passport) — données uniquement
        Route::post('/', [IdentityDocumentController::class, 'store'])->name('store');
        // Uploader le scan de la pièce (endpoint séparé)
        Route::post('file', [IdentityDocumentController::class, 'uploadFile'])->name('upload-file');
    });

    // ----------------------------------------------------------
    // SECTION 3 : PROFIL ENTREPRISE
    // ----------------------------------------------------------
    Route::prefix('company')->name('company.')->group(function () {
        // Voir son profil entreprise
        Route::get('/', [CompanyController::class, 'show'])->name('show');
        // Créer le profil entreprise — données textuelles uniquement
        Route::post('/', [CompanyController::class, 'store'])->name('store');
        // Modifier le profil entreprise
        Route::put('/', [CompanyController::class, 'update'])->name('update');
        // Uploader le logo (endpoint séparé des données)
        Route::post('logo', [CompanyController::class, 'uploadLogo'])->name('upload-logo');
    });

    // ----------------------------------------------------------
    // SECTION 4 : ANNONCES (LISTINGS)
    // ----------------------------------------------------------
    // Catégories ouvertes à son activité — alimente le formulaire d'annonce.
    // Un vendeur de véhicules n'y voit que « Véhicules », etc.
    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');

    Route::prefix('listings')->name('listings.')->group(function () {
        // Voir uniquement ses propres annonces avec filtres (status)
        Route::get('/', [ListingController::class, 'index'])->name('index');
        // Créer une nouvelle annonce → statut automatique : pending_validation
        // Données textuelles uniquement (titre, description, prix, catégorie...)
        Route::post('/', [ListingController::class, 'store'])->name('store');
        // Détail d'une de ses annonces
        Route::get('{listing}', [ListingController::class, 'show'])->name('show');
        // Modifier une annonce (uniquement si statut : draft ou rejected)
        Route::put('{listing}', [ListingController::class, 'update'])->name('update');
        // Supprimer une annonce (uniquement si statut : draft ou rejected)
        Route::delete('{listing}', [ListingController::class, 'destroy'])->name('destroy');

        // --- Images de l'annonce (endpoints séparés) ---
        // Uploader une ou plusieurs images pour une annonce
        Route::post('{listing}/images', [ListingController::class, 'uploadImages'])->name('upload-images');
        // Supprimer une image spécifique
        Route::delete('{listing}/images/{image}', [ListingController::class, 'deleteImage'])->name('delete-image');
    });

    // ----------------------------------------------------------
    // SECTION 5 : PAIEMENTS
    // ----------------------------------------------------------
    Route::prefix('payments')->name('payments.')->group(function () {
        // Historique de ses paiements
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        // Détail d'un paiement
        Route::get('{payment}', [PaymentController::class, 'show'])->name('show');
        // Initier le paiement des frais de publication d'une annonce
        // Selon le paramètre payment_gateway_active :
        //   → true  : mode gateway (numéro + OTP)
        //   → false : retourne les instructions de paiement manuel
        Route::post('initiate', [PaymentController::class, 'initiate'])->name('initiate');
        // Valider le paiement automatique Orange Money (numéro + OTP)
        Route::post('gateway-pay', [PaymentController::class, 'gatewayPay'])->name('gateway-pay');
    });

    // ----------------------------------------------------------
    // SECTION 6 : DOCUMENTS REÇUS DE L'ADMIN
    // ----------------------------------------------------------
    Route::prefix('documents')->name('documents.')->group(function () {
        // Lister tous les documents assignés au fournisseur connecté
        Route::get('/', [DocumentAssignmentController::class, 'index'])->name('index');
        // Voir un document assigné avec le fichier PDF téléchargeable
        Route::get('{assignment}', [DocumentAssignmentController::class, 'show'])->name('show');
        // Soumettre une réponse textuelle au document
        Route::post('{assignment}/respond', [DocumentAssignmentController::class, 'respond'])->name('respond');
        // Uploader le fichier justificatif de la réponse (endpoint séparé)
        Route::post('{assignment}/respond/file', [DocumentAssignmentController::class, 'uploadResponseFile'])->name('respond-file');
    });
});
