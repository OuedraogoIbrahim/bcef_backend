<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DocumentAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * DocumentAssignmentController (Provider) — Documents reçus de l'Admin
 *
 * Flux pour un document nécessitant une réponse :
 *   1. GET  /v1/provider/documents                      → Voir les documents reçus
 *   2. GET  /v1/provider/documents/{assignment}         → Télécharger le fichier PDF
 *   3. POST /v1/provider/documents/{assignment}/respond → Soumettre une réponse texte
 *   4. POST /v1/provider/documents/{assignment}/respond/file → Uploader le justificatif
 */
class DocumentAssignmentController extends Controller
{
    /**
     * Lister tous les documents assignés au fournisseur connecté.
     *
     * GET /v1/provider/documents
     * Paramètres : status (sent, submitted, approved, rejected)
     */
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()
            ->receivedDocuments()
            ->with(['document:id,title,description,requires_response,file_path'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate($request->per_page ?? 15));
    }

    /**
     * Voir un document assigné avec les détails et le lien vers le PDF.
     *
     * GET /v1/provider/documents/{assignment}
     */
    public function show(Request $request, DocumentAssignment $assignment): JsonResponse
    {
        $this->authorizeOwnership($request, $assignment);

        $assignment->load([
            'document:id,title,description,requires_response,file_path,created_at',
            'reviewer:id,first_name,last_name',
        ]);

        // Construire l'URL publique du PDF si disponible
        $fileUrl = $assignment->document?->file_path
            ? Storage::url($assignment->document->file_path)
            : null;

        return response()->json([
            'data'     => $assignment,
            'file_url' => $fileUrl,
        ]);
    }

    /**
     * Soumettre une réponse textuelle au document (données uniquement).
     * Le fichier justificatif est uploadé séparément.
     *
     * POST /v1/provider/documents/{assignment}/respond
     */
    public function respond(Request $request, DocumentAssignment $assignment): JsonResponse
    {
        $this->authorizeOwnership($request, $assignment);

        if ($refusal = $this->refuseIfClosed($assignment)) {
            return $refusal;
        }

        $request->validate([
            'response_notes' => ['required', 'string', 'min:5'],
        ]);

        $assignment->update([
            'response_notes' => $request->response_notes,
            'status'         => 'submitted',
            'responded_at'   => now(),
            // Nouvelle soumission : le motif du rejet précédent ne décrit plus
            // ce que l'administration a sous les yeux.
            'rejection_reason' => null,
        ]);

        AuditLog::record(
            'document_assignment.responded',
            "Fournisseur {$request->user()->first_name} {$request->user()->last_name} a soumis une réponse au document #{$assignment->document_id}.",
            $assignment
        );

        return response()->json([
            'message' => 'Réponse soumise avec succès. L\'administrateur va examiner votre réponse.',
            'data'    => $assignment->fresh('document'),
        ]);
    }

    /**
     * Uploader le fichier justificatif de la réponse (endpoint séparé).
     *
     * POST /v1/provider/documents/{assignment}/respond/file
     */
    public function uploadResponseFile(Request $request, DocumentAssignment $assignment): JsonResponse
    {
        $this->authorizeOwnership($request, $assignment);

        if ($refusal = $this->refuseIfClosed($assignment)) {
            return $refusal;
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);

        // Supprimer l'ancien fichier de réponse si existant
        if ($assignment->response_file_path) {
            Storage::disk('public')->delete($assignment->response_file_path);
        }

        $userId = $request->user()->id;
        $path   = $request->file('file')->store("document-responses/{$userId}", 'public');

        $assignment->update([
            'response_file_path' => $path,
            'status'             => 'submitted',
            'responded_at'       => now(),
            'rejection_reason'   => null,
        ]);

        AuditLog::record(
            'document_assignment.file_uploaded',
            "Fournisseur {$request->user()->first_name} {$request->user()->last_name} a uploadé un fichier de réponse pour le document #{$assignment->document_id}.",
            $assignment
        );

        return response()->json([
            'message'  => 'Fichier justificatif uploadé et réponse soumise pour examen.',
            'data'     => ['response_file_url' => Storage::url($path), 'status' => 'submitted'],
        ]);
    }

    /**
     * Refuse-t-on de recevoir une réponse sur cette assignation ?
     *
     * Renvoie la réponse d'erreur à retourner, ou `null` si le dépôt est permis.
     * Deux cas ferment la porte :
     *
     * - le document ne demande aucune réponse : l'accepter ferait basculer
     *   l'assignation en `submitted` et l'inscrirait dans la file d'examen de
     *   l'administration, pour une pièce purement informative ;
     * - la réponse est déjà approuvée : l'examen est clos.
     *
     * Un rejet, lui, laisse volontairement la main au fournisseur.
     */
    private function refuseIfClosed(DocumentAssignment $assignment): ?JsonResponse
    {
        if ($assignment->document?->requires_response === false) {
            return response()->json([
                'message' => 'Ce document est transmis à titre informatif : aucune réponse n\'est attendue.',
            ], 422);
        }

        if ($assignment->status === 'approved') {
            return response()->json(['message' => 'Ce document a déjà été approuvé.'], 422);
        }

        return null;
    }

    /**
     * Vérifier que l'assignation appartient bien au fournisseur connecté.
     */
    private function authorizeOwnership(Request $request, DocumentAssignment $assignment): void
    {
        if ($assignment->user_id !== $request->user()->id) {
            abort(403, 'Accès refusé. Ce document ne vous est pas assigné.');
        }
    }
}
