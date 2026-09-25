<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * PaymentController — Gestion des paiements
 *
 * Supporte deux modes selon le paramètre système payment_gateway_active :
 * - Automatique : Paiement via API Orange Money (webhook)
 * - Manuel      : L'admin enregistre le paiement et uploade la preuve
 *
 * Convention Fichiers :
 *   POST /payments            → Données textuelles du paiement manuel
 *   POST /payments/{id}/proof → Upload de la preuve visuelle (photo reçu)
 */
class PaymentController extends Controller
{
    /**
     * Lister tous les paiements avec filtres.
     *
     * GET /v1/admin/payments
     * Paramètres : type, status, user_id, is_manual, date_from, date_to
     */
    public function index(Request $request): JsonResponse
    {
        $query = Payment::with([
            'user:id,first_name,last_name,email,phone',
            'listing:id,title',
            'recordedBy:id,first_name,last_name',
        ]);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('is_manual')) {
            $query->where('is_manual', filter_var($request->is_manual, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        return response()->json($query->latest()->paginate($request->per_page ?? 20));
    }

    /**
     * Détail d'un paiement.
     *
     * GET /v1/admin/payments/{payment}
     */
    public function show(Payment $payment): JsonResponse
    {
        $payment->load('user', 'listing', 'recordedBy');

        return response()->json(['data' => $payment]);
    }

    /**
     * Enregistrer un paiement manuel (données textuelles uniquement).
     * La preuve visuelle est uploadée séparément via POST /payments/{id}/proof.
     *
     * POST /v1/admin/payments
     */
    public function store(Request $request): JsonResponse
    {
        $type = $request->input('type');

        $rules = [
            'type' => ['required', 'in:provider_publication_fee,client_lifetime_access'],
            'amount' => ['required', 'numeric', 'min:1'],
            'currency' => ['nullable', 'string', 'size:3'],
            'payment_method' => ['required', 'string'],
            'transaction_reference' => ['nullable', 'string', 'unique:payments,transaction_reference'],
            'admin_notes' => ['nullable', 'string'],
        ];

        if ($type === 'client_lifetime_access') {
            $rules['user_id'] = ['required', 'exists:users,id'];
            $rules['listing_id'] = ['nullable'];
        } elseif ($type === 'provider_publication_fee') {
            $rules['listing_id'] = ['required', 'exists:listings,id'];
            $rules['user_id'] = ['nullable', 'exists:users,id'];
        } else {
            $rules['user_id'] = ['required', 'exists:users,id'];
            $rules['listing_id'] = ['nullable', 'exists:listings,id'];
        }

        $data = $request->validate($rules);

        if ($data['type'] === 'client_lifetime_access') {
            $user = User::findOrFail($data['user_id']);
            if ($user->has_lifetime_access) {
                throw ValidationException::withMessages([
                    'user_id' => ["Ce client dispose déjà d'un accès à vie actif."],
                ]);
            }
            $data['listing_id'] = null;
        } elseif ($data['type'] === 'provider_publication_fee') {
            $listing = Listing::findOrFail($data['listing_id']);
            if ($listing->status === 'published') {
                throw ValidationException::withMessages([
                    'listing_id' => ["Cette annonce est déjà publiée."],
                ]);
            }
            $data['user_id'] = $listing->user_id;
        }

        $payment = Payment::create([
            ...$data,
            'currency' => $data['currency'] ?? 'XOF',
            'status' => 'pending', // En attente de confirmation de l'admin
            'is_manual' => true,
            'recorded_by' => auth()->id(),
        ]);

        AuditLog::record(
            'payment.manual_created',
            "Paiement manuel enregistré pour l'utilisateur #{$data['user_id']} — {$data['amount']} XOF ({$data['type']}).",
            $payment
        );

        return response()->json([
            'message' => 'Paiement enregistré. Uploadez la preuve puis confirmez le paiement.',
            'data' => $payment->load('user', 'listing'),
        ], 201);
    }

    /**
     * Uploader la preuve de paiement (photo reçu / capture SMS Orange Money).
     * Endpoint séparé des données du paiement.
     *
     * POST /v1/admin/payments/{payment}/proof
     */
    public function uploadProof(Request $request, Payment $payment): JsonResponse
    {
        $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        // Supprimer l'ancienne preuve si elle existe
        if ($payment->proof_file_path) {
            Storage::disk('public')->delete($payment->proof_file_path);
        }

        $path = $request->file('proof')->store('payments/proofs', 'public');
        $payment->update(['proof_file_path' => $path]);

        AuditLog::record(
            'payment.proof_uploaded',
            "Preuve de paiement uploadée pour le paiement #{$payment->id}.",
            $payment
        );

        return response()->json([
            'message' => 'Preuve de paiement uploadée avec succès.',
            'data' => ['proof_file_path' => Storage::url($path)],
        ]);
    }

    /**
     * Confirmer un paiement manuel et déclencher l'activation.
     *
     * Si type = client_lifetime_access  → has_lifetime_access = true sur l'utilisateur
     * Si type = provider_publication_fee → annonce passe en statut published
     *
     * PATCH /v1/admin/payments/{payment}/confirm
     */
    public function confirm(Payment $payment): JsonResponse
    {
        if ($payment->status === 'completed') {
            return response()->json(['message' => 'Ce paiement est déjà confirmé.'], 422);
        }

        if ($payment->type === 'client_lifetime_access') {
            if ($payment->user && $payment->user->has_lifetime_access) {
                return response()->json(['message' => "Ce client dispose déjà d'un accès à vie actif."], 422);
            }
        }

        if ($payment->type === 'provider_publication_fee') {
            if ($payment->listing && $payment->listing->status === 'published') {
                return response()->json(['message' => "Cette annonce est déjà publiée."], 422);
            }
        }

        $payment->update([
            'status' => 'completed',
            'paid_at' => now(),
        ]);

        // Activation selon le type de paiement
        if ($payment->type === 'client_lifetime_access') {
            $payment->user->update([
                'is_active'           => true,
                'has_lifetime_access' => true,
            ]);

            AuditLog::record(
                'payment.confirmed_lifetime_access',
                "Accès à vie activé pour {$payment->user->first_name} {$payment->user->last_name} après paiement de {$payment->amount} XOF.",
                $payment
            );
        }

        if ($payment->type === 'provider_publication_fee' && $payment->listing) {
            $payment->listing->update([
                'status' => 'published',
                'published_at' => now(),
            ]);

            AuditLog::record(
                'payment.confirmed_publication',
                "Annonce '{$payment->listing->title}' publiée après paiement de {$payment->amount} XOF par {$payment->user->first_name} {$payment->user->last_name}.",
                $payment
            );
        }

        return response()->json([
            'message' => 'Paiement confirmé et activation effectuée avec succès.',
            'data' => $payment->fresh('user', 'listing'),
        ]);
    }

    /**
     * Annuler un paiement en attente.
     *
     * PATCH /v1/admin/payments/{payment}/cancel
     */
    public function cancel(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->status === 'completed') {
            return response()->json(['message' => 'Un paiement déjà confirmé ne peut pas être annulé.'], 422);
        }

        if ($payment->status === 'cancelled') {
            return response()->json(['message' => 'Ce paiement est déjà annulé.'], 422);
        }

        $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $notes = $request->input('reason');
        $updatedNotes = $notes
            ? ($payment->admin_notes ? "{$payment->admin_notes}\n[Annulation] {$notes}" : "[Annulation] {$notes}")
            : $payment->admin_notes;

        $payment->update([
            'status'      => 'cancelled',
            'admin_notes' => $updatedNotes,
        ]);

        AuditLog::record(
            'payment.cancelled',
            "Paiement #{$payment->id} de {$payment->amount} XOF pour {$payment->user->first_name} {$payment->user->last_name} annulé par l'administrateur.",
            $payment
        );

        return response()->json([
            'message' => 'Paiement annulé avec succès.',
            'data'    => $payment->fresh('user', 'listing'),
        ]);
    }
}
