<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            // Mode de paiement : true si API Orange active, false si paiement manuel / guichet
            [
                'key' => 'payment_gateway_active',
                'value' => 'false',
                'description' => 'Indique si la passerelle de paiement automatisée (Orange Money API) est activée. Si faux, le mode de paiement manuel / guichet est appliqué.',
                'type' => 'boolean',
            ],
            [
                'key' => 'manual_payment_orange_number',
                'value' => '07000000',
                'description' => 'Numéro marchand Orange Money pour la réception des paiements manuels',
                'type' => 'string',
            ],
            [
                'key' => 'manual_payment_account_name',
                'value' => 'BCEF',
                'description' => 'Nom du compte bénéficiaire Orange Money pour les paiements manuels',
                'type' => 'string',
            ],
            [
                'key' => 'payment_orange_merchant_number',
                'value' => '07000000',
                'description' => 'Numéro marchand Orange Money de BCEF pour la réception des paiements manuels',
                'type' => 'string',
            ],
            [
                'key' => 'payment_manual_instructions',
                'value' => "Veuillez effectuer votre transfert Orange Money vers le numéro marchand 07 00 00 00 (BCEF / Seatle Expertise). Une fois le transfert effectué, veuillez contacter notre service client ou transmettre la capture d'écran du SMS de confirmation pour validation immédiate de votre compte ou de votre publication.",
                'description' => 'Instructions affichées aux clients et fournisseurs pour effectuer un paiement manuel',
                'type' => 'string',
            ],
            [
                'key' => 'client_lifetime_access_fee',
                'value' => '10000',
                'description' => 'Montant du paiement unique à vie pour les clients (en FCFA)',
                'type' => 'integer',
            ],
            [
                'key' => 'currency',
                'value' => 'XOF',
                'description' => 'Devise monétaire par défaut de la plateforme (FCFA)',
                'type' => 'string',
            ],
            [
                'key' => 'platform_name',
                'value' => 'BCEF',
                'description' => 'Nom officiel de la plateforme',
                'type' => 'string',
            ],
            [
                'key' => 'logo',
                'value' => '',
                'description' => "Logo officiel de l'entreprise (téléversement d'image)",
                'type' => 'string',
            ],
            [
                'key' => 'support_phone',
                'value' => '+226 25 00 00 00',
                'description' => 'Numéro de téléphone principal du service client BCEF',
                'type' => 'string',
            ],
            [
                'key' => 'support_whatsapp',
                'value' => '+226 70 00 00 00',
                'description' => 'Numéro WhatsApp officiel pour le support et la réception des preuves de paiement',
                'type' => 'string',
            ],
            [
                'key' => 'support_email',
                'value' => 'contact@bcef-expertise.com',
                'description' => 'Adresse email du support client',
                'type' => 'string',
            ],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }
}
