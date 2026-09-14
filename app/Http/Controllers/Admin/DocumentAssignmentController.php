<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminDocument;
use App\Models\AuditLog;
use App\Models\DocumentAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DocumentAssignmentController — Assignation et suivi des réponses fournisseurs
 *
 * Permet à l'admin :
 *   - D'assigner un document à un ou plusieurs fournisseurs
 *   - De consulter les statuts de réponse par fournisseur
 *   - D'approuver ou rejeter une réponse soumise
 */
class DocumentAssignmentController extends Controller
{
    /**
     * Lister les assignations d'un document spécifique.
     *
     * GET /v1/admin/documents/{document}/assignments
     */
    public function index(Request $request, AdminDocument $document): JsonResponse
    {
        $assignments = $document->assignments()
            ->with([
                'user:id,first_name,last_name,email,phone',
                'reviewer:id,first_name,last_name',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate($request->per_page ?? 20);

        return response()->json($assignments);
    }

    /**
     * Assigner un document à un ou plusieurs fournisseurs.
     * Les fournisseurs déjà assignés à ce document sont ignorés (pas de doublon).
     *
     * POST /v1/admin/documents/{document}/assign
     */
    public function assign(Request $request, AdminDocument $document): JsonResponse
    {
        $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['exists:users,id'],
        ]);

        // S'assurer que le fichier est bien uploadé avant d'assigner
        if (! $document->file_path) {
            return response()->json([
                'message' => 'Veuillez d\'abord uploader le fichier du document avant de l\'assigner.',
            ], 422);
        }

        $created = 0;
        $skipped = 0;

        foreach ($request->user_ids as $userId) {
            // Vérifier si une assignation existe déjà pour éviter les doublons
            $exists = $document->assignments()->where('user_id', $userId)->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            $document->assignments()->create([
                'user_id' => $userId,
                'status' => 'sent',
            ]);

            $created++;
        }

        AuditLog::record(
            'document_assignment.assigned',
            "Document '{$document->title}' assigné à {$created} fournisseur(s). {$skipped} déjà assigné(s).",
            $document
        );

        return response()->json([
            'message' => "{$created} assignation(s) créée(s). {$skipped} ignorée(s) (déjà assignée(s)).",
        ], 201);
    }

    /**
     * Approuver la réponse soumise par un fournisseur.
     *
     * PATCH /v1/admin/assignments/{assignment}/approve
     */
    public function approve(Request $request, DocumentAssignment $assignment): JsonResponse
    {
        if ($assignment->status !== 'submitted') {
            return response()->json([
                'message' => 'Seules les réponses soumises peuvent être approuvées.',
            ], 422);
        }

        $assignment->update([
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);

        AuditLog::record(
            'document_assignment.approved',
            "Réponse du fournisseur #{$assignment->user_id} au document #{$assignment->document_id} approuvée.",
            $assignment
        );

        return response()->json([
            'message' => 'Réponse approuvée avec succès.',
            'data' => $assignment->fresh('user', 'reviewer'),
        ]);
    }

    /**
     * Rejeter la réponse soumise par un fournisseur (motif obligatoire).
     * L'assignation passe à "rejected" : le fournisseur voit le motif et peut
     * déposer une nouvelle réponse, qui la ramènera à "submitted".
     *
     * PATCH /v1/admin/assignments/{assignment}/reject
     */
    public function reject(Request $request, DocumentAssignment $assignment): JsonResponse
    {
        if ($assignment->status !== 'submitted') {
            return response()->json([
                'message' => 'Seules les réponses soumises peuvent être rejetées.',
            ], 422);
        }

        $request->validate([
            'rejection_reason' => ['required', 'string', 'min:10'],
        ]);

        // "rejected" rend la main au fournisseur : le motif s'affiche sur sa
        // fiche et il peut déposer une nouvelle réponse.
        $assignment->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => $request->rejection_reason,
        ]);

        AuditLog::record(
            'document_assignment.rejected',
            "Réponse du fournisseur #{$assignment->user_id} rejetée. Motif : {$request->rejection_reason}",
            $assignment
        );

        return response()->json([
            'message' => 'Réponse rejetée. Le fournisseur pourra soumettre une nouvelle réponse.',
            'data' => $assignment->fresh('user'),
        ]);
    }
}
