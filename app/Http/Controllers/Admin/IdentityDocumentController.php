<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\IdentityDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * IdentityDocumentController — Gestion du KYC des fournisseurs
 *
 * Les fournisseurs soumettent leur CNIB ou Passeport depuis leur espace.
 * L'admin valide ou rejette depuis cet espace.
 */
class IdentityDocumentController extends Controller
{
    /**
     * Lister toutes les demandes KYC avec filtres.
     *
     * GET /v1/admin/kyc?status=pending
     */
    public function index(Request $request): JsonResponse
    {
        $query = IdentityDocument::with(['user:id,first_name,last_name,email,phone', 'verifier:id,first_name,last_name'])
            ->latest();

        // Filtre par statut : pending, approved, rejected
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $documents = $query->paginate($request->per_page ?? 20);

        return response()->json($documents);
    }

    /**
     * Détail d'une pièce d'identité avec les chemins de fichiers.
     *
     * GET /v1/admin/kyc/{document}
     */
    public function show(IdentityDocument $document): JsonResponse
    {
        $document->load(['user:id,first_name,last_name,email', 'verifier:id,first_name,last_name']);

        return response()->json(['data' => $document]);
    }

    /**
     * Approuver une pièce d'identité.
     * Active automatiquement is_identity_verified = true sur l'utilisateur.
     *
     * PATCH /v1/admin/kyc/{document}/approve
     */
    public function approve(IdentityDocument $document): JsonResponse
    {
        if ($document->status === 'approved') {
            return response()->json(['message' => 'Ce document est déjà approuvé.'], 422);
        }

        $document->update([
            'status' => 'approved',
            'verified_by' => auth()->id(),
            'verified_at' => now(),
            'rejection_reason' => null,
        ]);

        // Activer la vérification d'identité sur l'utilisateur
        $document->user->update(['is_identity_verified' => true]);

        AuditLog::record(
            'kyc.approved',
            "Pièce d'identité de {$document->user->first_name} {$document->user->last_name} approuvée.",
            $document,
            ['status' => 'pending'],
            ['status' => 'approved']
        );

        return response()->json([
            'message' => 'Pièce d\'identité approuvée. Le compte du fournisseur est maintenant vérifié.',
            'data' => $document->fresh('user'),
        ]);
    }

    /**
     * Rejeter une pièce d'identité avec un motif obligatoire.
     *
     * PATCH /v1/admin/kyc/{document}/reject
     */
    public function reject(Request $request, IdentityDocument $document): JsonResponse
    {
        $request->validate([
            'rejection_reason' => ['required', 'string', 'min:10'],
        ]);

        $document->update([
            'status' => 'rejected',
            'verified_by' => auth()->id(),
            'verified_at' => now(),
            'rejection_reason' => $request->rejection_reason,
        ]);

        // S'assurer que le statut de vérification est retiré
        $document->user->update(['is_identity_verified' => false]);

        AuditLog::record(
            'kyc.rejected',
            "Pièce d'identité de {$document->user->first_name} {$document->user->last_name} rejetée. Motif : {$request->rejection_reason}",
            $document
        );

        return response()->json([
            'message' => 'Pièce d\'identité rejetée.',
            'data' => $document->fresh(),
        ]);
    }
}
