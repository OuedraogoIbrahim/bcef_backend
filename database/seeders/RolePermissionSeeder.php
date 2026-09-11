<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Liste des permissions
        $permissions = [
            // Administration générale
            ['name' => 'Gérer les paramètres système', 'slug' => 'manage_settings'],
            ['name' => 'Gérer les rôles et permissions', 'slug' => 'manage_roles'],
            ['name' => 'Gérer les comptes utilisateurs', 'slug' => 'manage_users'],
            ['name' => 'Consulter les journaux d\'audit', 'slug' => 'view_audit_logs'],
            
            // Catalogue & Catégories
            ['name' => 'Gérer les catégories', 'slug' => 'manage_categories'],
            ['name' => 'Gérer la grille tarifaire', 'slug' => 'manage_publication_rates'],
            ['name' => 'Valider ou rejeter les annonces', 'slug' => 'validate_listings'],
            ['name' => 'Publier des annonces de location (Admin)', 'slug' => 'publish_rental'],
            
            // Partenaires et Chauffeurs
            ['name' => 'Gérer les partenaires locateurs', 'slug' => 'manage_rental_partners'],
            ['name' => 'Gérer le pool de chauffeurs', 'slug' => 'manage_drivers'],
            ['name' => 'Affecter les chauffeurs', 'slug' => 'assign_drivers'],
            
            // Conformité & Documents
            ['name' => 'Vérifier l\'identité des fournisseurs (KYC)', 'slug' => 'verify_identity'],
            ['name' => 'Envoyer des documents/contrats aux fournisseurs', 'slug' => 'send_documents'],
            ['name' => 'Gérer et enregistrer les paiements', 'slug' => 'manage_payments'],
            
            // Actions Fournisseurs
            ['name' => 'Publier des annonces de véhicules', 'slug' => 'publish_vehicle'],
            ['name' => 'Publier des annonces d\'électroménager', 'slug' => 'publish_appliance'],
            ['name' => 'Publier des offres de transport', 'slug' => 'publish_transport'],
            ['name' => 'Soumettre sa pièce d\'identité (KYC)', 'slug' => 'submit_identity'],
            ['name' => 'Consulter et signer les documents administratifs', 'slug' => 'respond_documents'],
            
            // Actions Clients
            ['name' => 'Consulter le catalogue public', 'slug' => 'view_catalog'],
            ['name' => 'Contacter un fournisseur (avec accès à vie)', 'slug' => 'contact_provider'],
        ];

        $createdPermissions = [];
        foreach ($permissions as $perm) {
            $createdPermissions[$perm['slug']] = Permission::updateOrCreate(
                ['slug' => $perm['slug']],
                ['name' => $perm['name']]
            );
        }

        // 2. Définition des Rôles
        $roles = [
            'admin' => [
                'name' => 'Administrateur Général',
                'description' => 'Accès complet à l\'ensemble de la plateforme BCEF',
                'permissions' => array_keys($createdPermissions), // Toutes les permissions
            ],
            'vehicle_seller' => [
                'name' => 'Vendeur Véhicule',
                'description' => 'Fournisseur autorisé à publier des annonces de véhicules',
                'permissions' => [
                    'publish_vehicle',
                    'submit_identity',
                    'respond_documents',
                    'view_catalog',
                ],
            ],
            'appliance_seller' => [
                'name' => 'Vendeur Électroménager',
                'description' => 'Fournisseur autorisé à publier des annonces d\'électroménager',
                'permissions' => [
                    'publish_appliance',
                    'submit_identity',
                    'respond_documents',
                    'view_catalog',
                ],
            ],
            'transporter' => [
                'name' => 'Transporteur',
                'description' => 'Fournisseur proposant des prestations de transport de marchandises',
                'permissions' => [
                    'publish_transport',
                    'submit_identity',
                    'respond_documents',
                    'view_catalog',
                ],
            ],
            'client' => [
                'name' => 'Client (Particulier ou Entreprise)',
                'description' => 'Utilisateur consultant le catalogue et initiant des contacts après paiement à vie',
                'permissions' => [
                    'view_catalog',
                    'contact_provider',
                ],
            ],
        ];

        foreach ($roles as $slug => $roleData) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $roleData['name'],
                    'description' => $roleData['description'],
                ]
            );

            // Synchronisation des permissions
            $permissionIds = [];
            foreach ($roleData['permissions'] as $permSlug) {
                if (isset($createdPermissions[$permSlug])) {
                    $permissionIds[] = $createdPermissions[$permSlug]->id;
                }
            }
            $role->permissions()->sync($permissionIds);
        }
    }
}
