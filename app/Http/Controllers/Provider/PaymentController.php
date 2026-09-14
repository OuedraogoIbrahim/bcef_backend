<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\PaymentService;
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

        $amount        = (float) ($listing->publication_fee ?? 0);
        $gatewayActive = PaymentService::isGatewayActive();

        if ($gatewayActive) {
            return response()->json([
                'message'    => 'Paiement sécurisé par Orange Money.',
                'mode'       => 'gateway',
                'amount'     => $amount,
                'currency'   => 'XOF',
                'method'     => 'Orange Money',
                'user_phone' => $user->phone ?? '',
                'listing'    => [
                    'id'    => $listing->id,
                    'title' => $listing->title,
                    'fee'   => $amount,
                ],
            ]);
        }

        // -------------------------------------------------------
        // MODE MANUEL : Instructions de paiement par virement/dépôt
        // L'admin enregistre le paiement et l'active ensuite
        // -------------------------------------------------------
        $orangeNumber = Setting::get('manual_payment_orange_number')
            ?: Setting::get('payment_orange_merchant_number')
            ?: 'Non configuré';
        $accountName  = Setting::get('manual_payment_account_name')
            ?: 'Non configuré';

        return response()->json([
            'message' => 'Le paiement en ligne n\'est pas encore disponible. Veuillez effectuer un paiement manuel.',
            'mode'    => 'manual',
            'instructions' => [
                'amount'        => $amount,
                'currency'      => 'XOF',
                'method'        => 'Orange Money',
                'orange_number' => $orangeNumber,
                'account_name'  => $accountName,
                'note'          => 'Après paiement, contactez notre service client avec votre reçu pour validation de votre annonce.',
            ],
            'listing' => [
                'id'    => $listing->id,
                'title' => $listing->title,
                'fee'   => $amount,
            ],
        ]);
    }

    /**
     * Valider le paiement automatique direct par Orange Money (numéro + OTP).
     *
     * POST /v1/provider/payments/gateway-pay
     * Body: { "listing_id": 1, "phone": "70000000", "otp": "123456" }
     */
    public function gatewayPay(Request $request, PaymentService $paymentService): JsonResponse
    {
        $request->validate([
            'listing_id' => ['required', 'exists:listings,id'],
            'phone'      => ['required', 'string', 'min:8'],
            'otp'        => ['required', 'string', 'min:4'],
        ]);

        $user    = $request->user();
        $listing = $user->listings()->findOrFail($request->listing_id);

        if ($listing->status !== 'awaiting_payment') {
            return response()->json([
                'message' => 'Cette annonce n\'est pas en attente de paiement.',
                'status'  => $listing->status,
            ], 422);
        }

        $existingPayment = Payment::where('listing_id', $listing->id)
            ->where('status', 'completed')
            ->first();

        if ($existingPayment) {
            return response()->json([
                'message' => 'Cette annonce a déjà été payée.',
                'data'    => $existingPayment,
            ], 422);
        }

        $amount = (float) ($listing->publication_fee ?? 0);

        $result = $paymentService->payWithOrangeMoney(
            user: $user,
            amount: $amount,
            phone: $request->phone,
            otp: $request->otp,
            type: 'provider_publication_fee',
            listing: $listing
        );

        if (!$result['success']) {
            return response()->json([
                'message' => $result['message'],
            ], 422);
        }

        return response()->json([
            'message' => 'Paiement Orange Money validé avec succès ! Votre annonce est maintenant publiée.',
            'data'    => $result['payment'],
            'listing' => $listing->fresh(),
        ]);
    }
}
