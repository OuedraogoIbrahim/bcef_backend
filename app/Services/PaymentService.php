<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Service de gestion des paiements de la plateforme BCEF.
 *
 * Gère actuellement les paiements automatiques Orange Money en mode simulation
 * (débit par numéro de téléphone et code d'autorisation OTP).
 * Prêt pour le branchement de l'API réelle Orange Money dès réception des identifiants.
 */
class PaymentService
{
    /**
     * Vérifie si la passerelle de paiement automatique Orange Money est activée.
     */
    public static function isGatewayActive(): bool
    {
        $val = Setting::get('payment_gateway_active');
        return $val === true || $val === 'true' || $val === '1' || $val === 1;
    }

    /**
     * Traite un paiement Orange Money direct avec numéro et OTP (mode simulation).
     *
     * @param User $user Utilisateur payeur (fournisseur ou client)
     * @param float $amount Montant à débiter en FCFA
     * @param string $phone Numéro de téléphone Orange Money
     * @param string $otp Code d'autorisation OTP à usage unique
     * @param string $type Type de paiement ('provider_publication_fee' ou 'client_lifetime_access')
     * @param Listing|null $listing Annonce concernée (pour les frais de publication)
     * @return array Résultat de l'opération ['success' => bool, 'payment' => Payment, 'message' => string]
     */
    public function payWithOrangeMoney(
        User $user,
        float $amount,
        string $phone,
        string $otp,
        string $type,
        ?Listing $listing = null
    ): array {
        $cleanedPhone = preg_replace('/[^0-9+]/', '', $phone);
        $cleanedOtp   = trim($otp);

        if (empty($cleanedPhone)) {
            return [
                'success' => false,
                'message' => 'Le numéro de téléphone Orange Money est requis.',
            ];
        }

        if (strlen($cleanedOtp) < 4) {
            return [
                'success' => false,
                'message' => 'Le code d\'autorisation OTP est invalide (4 chiffres minimum requis).',
            ];
        }

        // Création du paiement en base de données
        $transactionReference = 'OM-' . strtoupper(uniqid());
        $payment = Payment::create([
            'user_id'               => $user->id,
            'listing_id'            => $listing?->id,
            'type'                  => $type,
            'amount'                => $amount,
            'currency'              => 'XOF',
            'payment_method'        => 'orange_money',
            'status'                => 'pending',
            'is_manual'             => false,
            'transaction_reference' => $transactionReference,
            'admin_notes'           => "Paiement Orange Money initié pour {$cleanedPhone} (OTP: {$cleanedOtp})",
        ]);

        /* =====================================================================
         * SIMULATION D'APPEL À L'API ORANGE MONEY
         * =====================================================================
         * Lorsque l'API et l'URL Orange Money seront disponibles :
         *
         * $response = Http::withHeaders([
         *     'Authorization' => 'Bearer ' . config('services.orange.token'),
         *     'Content-Type'  => 'application/json',
         * ])->post(config('services.orange.api_url'), [
         *     'merchant_key' => config('services.orange.merchant_key'),
         *     'currency'     => 'XOF',
         *     'order_id'     => $payment->transaction_reference,
         *     'amount'       => $amount,
         *     'subscriber'   => $cleanedPhone,
         *     'otp'          => $cleanedOtp,
         * ]);
         *
         * if (!$response->successful()) {
         *     $payment->update(['status' => 'failed']);
         *     return ['success' => false, 'message' => 'Échec du prélèvement Orange Money.'];
         * }
         * ===================================================================== */

        // Mode simulation : le paiement est validé immédiatement
        $payment->update([
            'status'  => 'completed',
            'paid_at' => now(),
        ]);

        // Déclencher les activations correspondantes
        if ($type === 'provider_publication_fee' && $listing) {
            $listing->update([
                'status'       => 'published',
                'published_at' => now(),
            ]);

            AuditLog::record(
                'payment.gateway_publication_completed',
                "Paiement Orange Money réussi ({$amount} XOF) pour l'annonce '{$listing->title}'. Annonce automatiquement publiée.",
                $payment
            );
        } elseif ($type === 'client_lifetime_access') {
            $user->update([
                'is_active'           => true,
                'has_lifetime_access' => true,
            ]);

            AuditLog::record(
                'payment.gateway_lifetime_completed',
                "Paiement Orange Money réussi ({$amount} XOF). Accès à vie du client {$user->first_name} {$user->last_name} activé.",
                $payment
            );
        }

        return [
            'success' => true,
            'payment' => $payment->fresh(),
            'message' => 'Paiement Orange Money validé avec succès.',
        ];
    }
}
