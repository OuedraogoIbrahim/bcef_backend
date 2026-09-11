<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PaymentController (Provider) — Paiements des frais de publication
 *
 * Deux modes selon le paramètre système `payment_gateway_active` :
 *   true  → Retourne un payment_url Orange Money (API externe)
 *   false → Retourne les instructions de paiement manuel (le fournisseur
 *            contacte l'admin qui enregistre le paiement côté admin)
 */
class PaymentController extends Controller
{
    /**
     * Historique de ses paiements.
     *
     * GET /v1/provider/payments
     */
    public function index(Request $request): JsonResponse
    {
        $payments = $request->user()
            ->payments()
            ->with('listing:id,title,status')
            ->latest()
            ->paginate($request->per_page ?? 15);

        return response()->json($payments);
    }

    /**
     * Détail d'un paiement.
     *
     * GET /v1/provider/payments/{payment}
     */
    public function show(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Accès refusé.'], 403);
        }

        $payment->load('listing:id,title,status,publication_fee');

        return response()->json(['data' => $payment]);
    }

    /**
     * Initier le paiement des frais de publication pour une annonce.
     *
     * POST /v1/provider/payments/initiate
     * Body: { "listing_id": 1 }
     *
     * Selon payment_gateway_active :
     *   - true  → Simule appel Orange Money → retourne payment_url
     *   - false → Retourne instructions de paiement manuel
     */
    public function initiate(Request $request): JsonResponse
    {
        $request->validate([
            'listing_id' => ['required', 'exists:listings,id'],
        ]);

        $user    = $request->user();
        $listing = $user->listings()->findOrFail($request->listing_id);

        // Vérifier que l'annonce est bien en attente de paiement
        if ($listing->status !== 'awaiting_payment') {
            return response()->json([
                'message' => 'Cette annonce n\'est pas en attente de paiement.',
                'status'  => $listing->status,
            ], 422);
        }

        // Vérifier qu'il n'y a pas déjà un paiement en cours pour cette annonce
        $existingPayment = Payment::where('listing_id', $listing->id)
            ->whereIn('status', ['pending', 'completed'])
            ->first();

        if ($existingPayment) {
            return response()->json([
                'message' => $existingPayment->status === 'completed'
                    ? 'Cette annonce a déjà été payée.'
                    : 'Un paiement est déjà en cours pour cette annonce.',
                'data' => $existingPayment,
            ], 422);
        }

        $amount             = $listing->publication_fee ?? 0;
        $gatewayActive      = Setting::get('payment_gateway_active') === 'true';

        if ($gatewayActive) {
            // -------------------------------------------------------
            // MODE AUTOMATIQUE : Intégration Orange Money (simulation)
            // En production : appel à l'API Orange Money ici
            // -------------------------------------------------------
            $payment = Payment::create([
                'user_id'               => $user->id,
                'listing_id'            => $listing->id,
                'type'                  => 'provider_publication_fee',
                'amount'                => $amount,
                'currency'              => 'XOF',
                'payment_method'        => 'orange_money',
                'status'                => 'pending',
                'is_manual'             => false,
                'transaction_reference' => 'OM-' . strtoupper(uniqid()),
            ]);

            AuditLog::record(
                'payment.initiated_gateway',
                "Fournisseur {$user->first_name} {$user->last_name} a initié un paiement Orange Money de {$amount} XOF pour l'annonce '{$listing->title}'.",
                $payment
            );

            return response()->json([
                'message'     => 'Paiement Orange Money initié.',
                'mode'        => 'gateway',
                'payment_url' => "https://api.orange.com/orange-money-webpay/bf/v1/webpayment?token={$payment->transaction_reference}",
                'data'        => $payment,
            ]);
        }

        // -------------------------------------------------------
        // MODE MANUEL : Instructions de paiement par virement/dépôt
        // L'admin enregistre le paiement et l'active ensuite
        // -------------------------------------------------------
        $orangeNumber   = Setting::get('manual_payment_orange_number') ?? 'Non configuré';
        $accountName    = Setting::get('manual_payment_account_name') ?? 'BCEF / Seatle Expertise';

        return response()->json([
            'message' => 'Le paiement en ligne n\'est pas encore disponible. Veuillez effectuer un paiement manuel.',
            'mode'    => 'manual',
            'instructions' => [
                'amount'         => $amount,
                'currency'       => 'XOF',
                'method'         => 'Orange Money',
                'orange_number'  => $orangeNumber,
                'account_name'   => $accountName,
                'reference'      => "BCEF-PUB-{$listing->id}-{$user->id}",
                'note'           => 'Après paiement, contactez l\'administration avec votre reçu. Référence : BCEF-PUB-' . $listing->id . '-' . $user->id,
            ],
            'listing' => [
                'id'    => $listing->id,
                'title' => $listing->title,
                'fee'   => $amount,
            ],
        ]);
    }
}
