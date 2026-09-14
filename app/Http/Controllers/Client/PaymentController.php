<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PaymentController (Client) — Activation du compte (accès à vie)
 *
 * Un client doit payer un accès à vie unique pour voir les coordonnées
 * des fournisseurs (téléphone, email, WhatsApp).
 *
 * Double mode selon le paramètre système `payment_gateway_active` :
 *   true  → URL de paiement Orange Money (API externe)
 *   false → Instructions de virement manuel (admin confirme ensuite)
 */
class PaymentController extends Controller
{
    /**
     * Historique des paiements du client connecté.
     *
     * GET /v1/client/payments
     */
    public function index(Request $request): JsonResponse
    {
        $payments = $request->user()
            ->payments()
            ->latest()
            ->paginate($request->per_page ?? 15);

        return response()->json($payments);
    }

    /**
     * Détail d'un paiement.
     *
     * GET /v1/client/payments/{payment}
     */
    public function show(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Accès refusé.'], 403);
        }

        return response()->json(['data' => $payment]);
    }

    /**
     * Initier le paiement d'activation du compte (accès à vie).
     *
     * POST /v1/client/payments/activate
     *
     * Logique :
     *   - Si has_lifetime_access = true → déjà activé, refus
     *   - Si paiement pending existant  → retourner ses instructions
     *   - Sinon, créer un paiement selon le mode (gateway / manuel)
     */
    public function activateAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        // Vérifier si le compte est déjà activé
        if ($user->has_lifetime_access) {
            return response()->json([
                'message' => 'Votre compte est déjà activé. Vous avez accès aux coordonnées de tous les fournisseurs.',
            ], 422);
        }

        // Vérifier s'il existe déjà un paiement en attente ou complété
        $existingPayment = Payment::where('user_id', $user->id)
            ->where('type', 'client_lifetime_access')
            ->whereIn('status', ['pending', 'completed'])
            ->first();

        if ($existingPayment) {
            if ($existingPayment->status === 'completed') {
                return response()->json(['message' => 'Paiement déjà confirmé. Votre compte sera activé sous peu.'], 422);
            }

            // Retourner le paiement en attente déjà existant
            return response()->json([
                'message' => 'Un paiement est déjà en cours. Veuillez le finaliser.',
                'data'    => $existingPayment,
            ], 422);
        }

        // Récupérer le montant depuis les paramètres système
        $amount        = (float) (Setting::get('client_lifetime_access_fee') ?? Setting::get('lifetime_access_fee') ?? 10000);
        $gatewayActive = PaymentService::isGatewayActive();

        if ($gatewayActive) {
            return response()->json([
                'message'    => 'Paiement sécurisé par Orange Money.',
                'mode'       => 'gateway',
                'amount'     => $amount,
                'currency'   => 'XOF',
                'method'     => 'Orange Money',
                'user_phone' => $user->phone ?? '',
            ]);
        }

        // ----------------------------------------------------------
        // MODE MANUEL : Instructions de paiement par Orange Money
        // L'admin enregistre et confirme le paiement depuis son espace
        // ----------------------------------------------------------
        $orangeNumber = Setting::get('manual_payment_orange_number')
            ?: Setting::get('payment_orange_merchant_number')
            ?: 'Non configuré';
        $accountName  = Setting::get('manual_payment_account_name')
            ?: 'BCEF / Seatle Expertise';

        // Créer un enregistrement de paiement en attente pour le tracking
        $payment = Payment::create([
            'user_id'               => $user->id,
            'type'                  => 'client_lifetime_access',
            'amount'                => $amount,
            'currency'              => 'XOF',
            'payment_method'        => 'manual_transfer',
            'status'                => 'pending',
            'is_manual'             => true,
            'transaction_reference' => 'MAN-ACT-' . strtoupper(uniqid()),
        ]);

        AuditLog::record(
            'payment.client_activation_manual',
            "Client {$user->first_name} {$user->last_name} a demandé l'activation manuelle ({$amount} XOF).",
            $payment
        );

        return response()->json([
            'message' => 'Effectuez le paiement selon les instructions ci-dessous, puis contactez l\'administration avec votre reçu.',
            'mode'    => 'manual',
            'instructions' => [
                'amount'        => $amount,
                'currency'      => 'XOF',
                'method'        => 'Orange Money',
                'orange_number' => $orangeNumber,
                'account_name'  => $accountName,
                'note'          => 'Envoyez votre reçu de paiement à l\'administration pour validation de votre accès.',
            ],
            'data' => $payment,
        ]);
    }

    /**
     * Valider le paiement d'accès à vie par Orange Money (numéro + OTP).
     *
     * POST /v1/client/payments/gateway-activate
     * Body: { "phone": "70000000", "otp": "123456" }
     */
    public function gatewayActivate(Request $request, PaymentService $paymentService): JsonResponse
    {
        $request->validate([
            'phone' => ['required', 'string', 'min:8'],
            'otp'   => ['required', 'string', 'min:4'],
        ]);

        $user = $request->user();

        if ($user->has_lifetime_access) {
            return response()->json([
                'message' => 'Votre compte est déjà activé.',
            ], 422);
        }

        $amount = (float) (Setting::get('client_lifetime_access_fee') ?? Setting::get('lifetime_access_fee') ?? 10000);

        $result = $paymentService->payWithOrangeMoney(
            user: $user,
            amount: $amount,
            phone: $request->phone,
            otp: $request->otp,
            type: 'client_lifetime_access'
        );

        if (!$result['success']) {
            return response()->json([
                'message' => $result['message'],
            ], 422);
        }

        return response()->json([
            'message' => 'Paiement Orange Money validé avec succès ! Votre accès à vie est activé.',
            'data'    => $result['payment'],
            'user'    => $user->fresh(),
        ]);
    }
}
