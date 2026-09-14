<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\IdentityDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * IdentityDocumentController (Provider) — Soumission KYC par le fournisseur
 *
 * Flux :
 *   1. POST /v1/provider/kyc        → Déclarer le type de pièce (cnib, passport)
 *   2. POST /v1/provider/kyc/file   → Uploader le scan/photo de la pièce
 *   3. L'Admin valide ou rejette depuis son espace /v1/admin/kyc
 *
 * Si rejected, le fournisseur peut soumettre une nouvelle pièce.
 */
class IdentityDocumentController extends Controller
{
    /**
     * Voir son KYC actuel et son statut de vérification.
     *
     * GET /v1/provider/kyc
     */
    public function show(Request $request): JsonResponse
    {
        $document = $request->user()
            ->latestIdentityDocument()
            ->with('verifier:id,first_name,last_name')
            ->first();

        if (! $document) {
            return response()->json([
                'message' => 'Aucune pièce d\'identité soumise. Veuillez soumettre votre CNIB ou Passeport.',
                'data'    => null,
            ]);
        }

        return response()->json(['data' => $document]);
    }

    /**
     * Déclarer une pièce d'identité (données uniquement).
     * Le fichier est uploadé séparément via POST /kyc/file
     *
     * POST /v1/provider/kyc
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        // Vérifier qu'il n'a pas déjà une pièce en attente ou approuvée
        $existing = $user->latestIdentityDocument()->first();

        if ($existing && in_array($existing->status, ['pending', 'approved'])) {
            return response()->json([
                'message' => $existing->status === 'pending'
                    ? 'Vous avez déjà une pièce d\'identité en cours de vérification.'
                    : 'Votre identité est déjà vérifiée.',
            ], 422);
        }

        $data = $request->validate([
            'document_type' => ['required', 'in:cnib,passport'],
            'document_number' => ['required', 'string', 'max:50'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $document = $user->identityDocuments()->create([
            ...$data,
            'status' => 'pending',
        ]);

        AuditLog::record(
            'kyc.submitted',
            "Fournisseur {$user->first_name} {$user->last_name} a soumis une pièce d'identité ({$data['document_type']}).",
            $document
        );

        return response()->json([
            'message' => 'Pièce d\'identité enregistrée. Veuillez maintenant uploader le scan via POST /v1/provider/kyc/file.',
            'data'    => $document,
        ], 201);
    }

    /**
     * Uploader le scan/photo de la pièce d'identité (endpoint séparé).
     *
     * POST /v1/provider/kyc/file
     */
    public function uploadFile(Request $request): JsonResponse
    {
        $user = $request->user();
        $document = $user->latestIdentityDocument()->first();

        if (! $document) {
            return response()->json([
                'message' => 'Veuillez d\'abord déclarer votre pièce d\'identité via POST /v1/provider/kyc.',
            ], 422);
        }

        if ($document->status === 'approved') {
            return response()->json(['message' => 'Votre identité est déjà vérifiée.'], 422);
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'side' => ['nullable', 'string', 'in:front,back'],
        ]);

        $side = $request->input('side', 'front');
        $column = $side === 'back' ? 'back_file_path' : 'front_file_path';

        // Supprimer l'ancien fichier si présent
        if ($document->$column) {
            Storage::disk('public')->delete($document->$column);
        }

        $path = $request->file('file')->store("kyc/{$user->id}", 'public');

        $document->update([
            $column  => $path,
            'status' => 'pending',
        ]);

        $label = $side === 'back' ? 'le verso' : 'le recto';
        AuditLog::record(
            'kyc.file_uploaded',
            "Fournisseur {$user->first_name} {$user->last_name} a uploadé {$label} de sa pièce d'identité.",
            $document
        );

        return response()->json([
            'message' => 'Document uploadé avec succès. L\'administrateur va procéder à la vérification.',
            'data'    => [
                'file_uploaded' => true,
                'side'          => $side,
                'status'        => 'pending',
            ],
        ]);
    }
}
