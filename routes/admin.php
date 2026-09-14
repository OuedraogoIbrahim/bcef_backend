<?php

use App\Http\Controllers\Admin\AdminDocumentController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DocumentAssignmentController;
use App\Http\Controllers\Admin\DriverAssignmentController;
use App\Http\Controllers\Admin\DriverController;
use App\Http\Controllers\Admin\IdentityDocumentController;
use App\Http\Controllers\Admin\ListingController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PublicationRateController;
use App\Http\Controllers\Admin\RentalPartnerController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes Admin — BCEF / Seatle Expertise API
|--------------------------------------------------------------------------
| Préfixe : /v1/admin  (défini dans bootstrap/app.php)
| Authentification : Laravel Sanctum (auth:sanctum)
| RBAC : middleware('role:admin')
|
| Convention fichiers :
|   - Données        → POST/PUT /resource
|   - Fichiers/images → POST /resource/{id}/images (ou /logo, /file, /proof)
*/

// ============================================================
// SECTION 1 : AUTHENTIFICATION (routes publiques)
// ============================================================
// Ces routes ne nécessitent pas d'authentification
Route::prefix('auth')->name('auth.')->group(function () {
    // Connexion de l'administrateur, retourne un token Sanctum
    Route::post('login', [AuthController::class, 'login'])->name('login');
});

// ============================================================
// SECTIONS PROTÉGÉES — Sanctum + RBAC Admin
// ============================================================
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {

    // ----------------------------------------------------------
    // AUTH — Routes protégées
    // ----------------------------------------------------------
    Route::prefix('auth')->name('auth.')->group(function () {
        // Déconnexion et révocation du token courant
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        // Profil de l'administrateur connecté
        Route::get('me', [AuthController::class, 'me'])->name('me');
    });

    // ----------------------------------------------------------
    // SECTION 2 : TABLEAU DE BORD
    // ----------------------------------------------------------
    // Statistiques globales : annonces, paiements, KYC, utilisateurs
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ----------------------------------------------------------
    // SECTION 3 : PARAMÈTRES SYSTÈME
    // ----------------------------------------------------------
    Route::prefix('settings')->name('settings.')->middleware('permission:manage_settings')->group(function () {
        // Liste de tous les paramètres système
        Route::get('/', [SettingController::class, 'index'])->name('index');
        // Upload du logo officiel de la plateforme
        Route::post('logo', [SettingController::class, 'uploadLogo'])->name('upload-logo');
        // Suppression du logo officiel
        Route::delete('logo', [SettingController::class, 'deleteLogo'])->name('delete-logo');
        // Mise à jour d'un paramètre par sa clé unique
        Route::put('{key}', [SettingController::class, 'update'])->name('update');
    });

    // ----------------------------------------------------------
    // SECTION 4 : RBAC — RÔLES & PERMISSIONS
    // ----------------------------------------------------------
    // Gestion des Rôles
    Route::prefix('roles')->name('roles.')->middleware('permission:manage_roles')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::get('{role}', [RoleController::class, 'show'])->name('show');
        Route::put('{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('{role}', [RoleController::class, 'destroy'])->name('destroy');
        // Synchroniser les permissions d'un rôle
        Route::post('{role}/permissions', [RoleController::class, 'syncPermissions'])->name('sync-permissions');
    });

    // Gestion des Permissions
    Route::prefix('permissions')->name('permissions.')->middleware('permission:manage_roles')->group(function () {
        Route::get('/', [PermissionController::class, 'index'])->name('index');
        Route::post('/', [PermissionController::class, 'store'])->name('store');
        Route::put('{permission}', [PermissionController::class, 'update'])->name('update');
        Route::delete('{permission}', [PermissionController::class, 'destroy'])->name('destroy');
    });

    // ----------------------------------------------------------
    // SECTION 5 : GESTION DES UTILISATEURS
    // ----------------------------------------------------------
    Route::prefix('users')->name('users.')->middleware('permission:manage_users')->group(function () {
        // Liste avec filtres (rôle, statut, recherche)
        Route::get('/', [UserController::class, 'index'])->name('index');
        // Création d'un compte fournisseur ou client par l'admin
        Route::post('/', [UserController::class, 'store'])->name('store');
        // Détail d'un utilisateur avec ses rôles, company et KYC
        Route::get('{user}', [UserController::class, 'show'])->name('show');
        // Modification des informations d'un utilisateur
        Route::put('{user}', [UserController::class, 'update'])->name('update');
        // Activer / Désactiver un compte (is_active toggle)
        Route::patch('{user}/toggle-active', [UserController::class, 'toggleActive'])->name('toggle-active');
        // Affecter un rôle à un utilisateur
        Route::post('{user}/roles', [UserController::class, 'assignRole'])->name('assign-role');
        // Suppression douce (soft delete)
        Route::delete('{user}', [UserController::class, 'destroy'])->name('destroy');

        // --- Profil Entreprise du Fournisseur ---
        Route::prefix('{user}/company')->name('company.')->group(function () {
            // Voir le profil entreprise
            Route::get('/', [CompanyController::class, 'show'])->name('show');
            // Créer le profil entreprise (données textuelles uniquement)
            Route::post('/', [CompanyController::class, 'store'])->name('store');
            // Modifier le profil entreprise
            Route::put('/', [CompanyController::class, 'update'])->name('update');
            // Upload séparé du logo de l'entreprise
            Route::post('logo', [CompanyController::class, 'uploadLogo'])->name('upload-logo');
        });
    });

    // ----------------------------------------------------------
    // SECTION 6 : KYC — PIÈCES D'IDENTITÉ FOURNISSEURS
    // ----------------------------------------------------------
    Route::prefix('kyc')->name('kyc.')->middleware('permission:verify_identity')->group(function () {
        // Liste de toutes les demandes KYC (filtre : pending, approved, rejected)
        Route::get('/', [IdentityDocumentController::class, 'index'])->name('index');
        // Détail d'une pièce d'identité avec les fichiers
        Route::get('{document}', [IdentityDocumentController::class, 'show'])->name('show');
        // Valider la pièce d'identité → is_identity_verified = true sur l'utilisateur
        Route::patch('{document}/approve', [IdentityDocumentController::class, 'approve'])->name('approve');
        // Rejeter avec un motif obligatoire
        Route::patch('{document}/reject', [IdentityDocumentController::class, 'reject'])->name('reject');
    });

    // ----------------------------------------------------------
    // SECTION 7 : CATÉGORIES DU CATALOGUE
    // ----------------------------------------------------------
    Route::prefix('categories')->name('categories.')->middleware('permission:manage_categories')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->name('index');
        Route::post('/', [CategoryController::class, 'store'])->name('store');
        Route::get('{category}', [CategoryController::class, 'show'])->name('show');
        Route::put('{category}', [CategoryController::class, 'update'])->name('update');
        // Activer / Désactiver une catégorie (is_active toggle)
        Route::patch('{category}/toggle-active', [CategoryController::class, 'toggleActive'])->name('toggle-active');
        Route::delete('{category}', [CategoryController::class, 'destroy'])->name('destroy');
    });

    // ----------------------------------------------------------
    // SECTION 8 : GRILLE TARIFAIRE DES PUBLICATIONS
    // ----------------------------------------------------------
    Route::prefix('publication-rates')->name('publication-rates.')->middleware('permission:manage_publication_rates')->group(function () {
        Route::get('/', [PublicationRateController::class, 'index'])->name('index');
        Route::put('{rate}', [PublicationRateController::class, 'update'])->name('update');
    });

    // ----------------------------------------------------------
    // SECTION 9 : PARTENAIRES LOCATEURS (usage interne)
    // ----------------------------------------------------------
    Route::prefix('rental-partners')->name('rental-partners.')->middleware('permission:manage_rental_partners')->group(function () {
        Route::get('/', [RentalPartnerController::class, 'index'])->name('index');
        Route::post('/', [RentalPartnerController::class, 'store'])->name('store');
        Route::get('{partner}', [RentalPartnerController::class, 'show'])->name('show');
        Route::put('{partner}', [RentalPartnerController::class, 'update'])->name('update');
        Route::patch('{partner}/toggle-active', [RentalPartnerController::class, 'toggleActive'])->name('toggle-active');
        Route::delete('{partner}', [RentalPartnerController::class, 'destroy'])->name('destroy');
    });

    // ----------------------------------------------------------
    // SECTION 10 : POOL DE CHAUFFEURS
    // ----------------------------------------------------------
    Route::prefix('drivers')->name('drivers.')->middleware('permission:manage_drivers')->group(function () {
        // Liste des chauffeurs (filtre : statut, type de permis)
        Route::get('/', [DriverController::class, 'index'])->name('index');
        Route::post('/', [DriverController::class, 'store'])->name('store');
        Route::get('{driver}', [DriverController::class, 'show'])->name('show');
        Route::put('{driver}', [DriverController::class, 'update'])->name('update');
        // Changer le statut : available, on_mission, inactive
        Route::patch('{driver}/status', [DriverController::class, 'updateStatus'])->name('update-status');
        Route::delete('{driver}', [DriverController::class, 'destroy'])->name('destroy');
        Route::post('{driver}/restore', [DriverController::class, 'restore'])->name('restore');
    });

    // Affectations des chauffeurs
    Route::prefix('driver-assignments')->name('driver-assignments.')->middleware('permission:assign_drivers')->group(function () {
        Route::get('/', [DriverAssignmentController::class, 'index'])->name('index');
        Route::post('/', [DriverAssignmentController::class, 'store'])->name('store');
        Route::get('{assignment}', [DriverAssignmentController::class, 'show'])->name('show');
        Route::put('{assignment}', [DriverAssignmentController::class, 'update'])->name('update');
        // Changer le statut : planned, in_progress, completed, cancelled
        Route::patch('{assignment}/status', [DriverAssignmentController::class, 'updateStatus'])->name('update-status');
    });

    // ----------------------------------------------------------
    // SECTION 11 : ANNONCES (LISTINGS)
    // ----------------------------------------------------------
    Route::prefix('listings')->name('listings.')->middleware('permission:validate_listings,publish_rental')->group(function () {
        // Liste avec filtres (statut, catégorie, fournisseur)
        Route::get('/', [ListingController::class, 'index'])->name('index');
        // Créer une annonce de location (admin uniquement)
        // Données textuelles — les images sont uploadées séparément
        Route::post('/', [ListingController::class, 'store'])->name('store');
        Route::get('{listing}', [ListingController::class, 'show'])->name('show');
        Route::put('{listing}', [ListingController::class, 'update'])->name('update');

        // --- Images de l'annonce (endpoint séparé) ---
        // Upload d'une ou plusieurs images
        Route::post('{listing}/images', [ListingController::class, 'uploadImages'])->name('upload-images');
        // Supprimer une image spécifique
        Route::delete('{listing}/images/{image}', [ListingController::class, 'deleteImage'])->name('delete-image');

        // --- Actions de validation ---
        // Valider l'annonce → statut passe à awaiting_payment, calcul du tarif de publication
        Route::patch('{listing}/approve', [ListingController::class, 'approve'])->name('approve');
        // Rejeter l'annonce avec motif obligatoire
        Route::patch('{listing}/reject', [ListingController::class, 'reject'])->name('reject');
        // Archiver une annonce publiée
        Route::patch('{listing}/archive', [ListingController::class, 'archive'])->name('archive');
        // Suppression douce
        Route::delete('{listing}', [ListingController::class, 'destroy'])->name('destroy');
    });

    // ----------------------------------------------------------
    // SECTION 12 : PAIEMENTS
    // ----------------------------------------------------------
    Route::prefix('payments')->name('payments.')->middleware('permission:manage_payments')->group(function () {
        // Liste avec filtres (type, statut, user, période)
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        Route::get('{payment}', [PaymentController::class, 'show'])->name('show');
        // Enregistrer un paiement manuel (données textuelles)
        Route::post('/', [PaymentController::class, 'store'])->name('store');
        // Upload séparé de la preuve de paiement (photo reçu, capture SMS)
        Route::post('{payment}/proof', [PaymentController::class, 'uploadProof'])->name('upload-proof');
        // Confirmer le paiement manuel → active le client ou publie l'annonce
        Route::patch('{payment}/confirm', [PaymentController::class, 'confirm'])->name('confirm');
        // Annuler un paiement en attente
        Route::patch('{payment}/cancel', [PaymentController::class, 'cancel'])->name('cancel');
    });

    // ----------------------------------------------------------
    // SECTION 13 : DOCUMENTS ADMINISTRATIFS
    // ----------------------------------------------------------
    Route::prefix('documents')->name('documents.')->middleware('permission:send_documents')->group(function () {
        // Liste de tous les documents créés par l'admin
        Route::get('/', [AdminDocumentController::class, 'index'])->name('index');
        // Créer les métadonnées du document (titre, description, requires_response)
        Route::post('/', [AdminDocumentController::class, 'store'])->name('store');
        // Détail d'un document avec la liste des assignations et leurs statuts
        Route::get('{document}', [AdminDocumentController::class, 'show'])->name('show');
        // Modifier les métadonnées d'un document
        Route::put('{document}', [AdminDocumentController::class, 'update'])->name('update');
        // Upload séparé du fichier PDF du document
        Route::post('{document}/file', [AdminDocumentController::class, 'uploadFile'])->name('upload-file');
        Route::delete('{document}', [AdminDocumentController::class, 'destroy'])->name('destroy');

        // --- Assignation aux fournisseurs ---
        // Assigner ce document à un ou plusieurs fournisseurs
        Route::post('{document}/assign', [DocumentAssignmentController::class, 'assign'])->name('assign');
        // Lister les assignations et statuts de réponse pour ce document
        Route::get('{document}/assignments', [DocumentAssignmentController::class, 'index'])->name('assignments.index');
    });

    // Actions sur les assignations individuelles
    Route::prefix('assignments')->name('assignments.')->middleware('permission:send_documents')->group(function () {
        // Approuver la réponse soumise par un fournisseur
        Route::patch('{assignment}/approve', [DocumentAssignmentController::class, 'approve'])->name('approve');
        // Rejeter la réponse avec motif obligatoire
        Route::patch('{assignment}/reject', [DocumentAssignmentController::class, 'reject'])->name('reject');
    });

    // ----------------------------------------------------------
    // SECTION 14 : JOURNAL D'AUDIT (Lecture seule pour l'Admin Général)
    // ----------------------------------------------------------
    Route::prefix('audit-logs')->name('audit-logs.')->middleware('permission:view_audit_logs')->group(function () {
        // Liste paginée avec filtres (action, user_id, date_from, date_to)
        Route::get('/', [AuditLogController::class, 'index'])->name('index');
        // Détail d'une entrée d'audit
        Route::get('{log}', [AuditLogController::class, 'show'])->name('show');
    });
});
