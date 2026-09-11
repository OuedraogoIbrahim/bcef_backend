<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminDocument;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * AdminDocumentController — Gestion des documents/contrats envoyés aux fournisseurs
 *
 * Convention Fichiers :
 *   POST /v1/admin/documents              → Métadonnées uniquement (titre, description)
 *   POST /v1/admin/documents/{id}/file    → Upload du fichier PDF (endpoint séparé)
 */
class AdminDocumentController extends Controller
{
    /**
     * Lister tous les documents avec le nombre d'assignations par statut.
     *
     * GET /v1/admin/documents
     */
    public function index(Request $request): JsonResponse
    {
        $query = AdminDocument::with('creator:id,first_name,last_name')
            ->withCount([
                'assignments',
                'assignments as sent_count' => fn ($q) => $q->where('status', 'sent'),
                'assignments as submitted_count' => fn ($q) => $q->where('status', 'submitted'),
                'assignments as approved_count' => fn ($q) => $q->where('status', 'approved'),
            ])
            ->latest();

        return response()->json($query->paginate($request->per_page ?? 20));
    }

    /**
     * Créer un document avec ses métadonnées (sans le fichier).
     * Le fichier PDF est uploadé séparément.
     *
     * POST /v1/admin/documents
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'requires_response' => ['sometimes', 'boolean'],
        ]);

        $document = AdminDocument::create([
            ...$data,
            'created_by' => auth()->id(),
            'requires_response' => $data['requires_response'] ?? false,
        ]);

        AuditLog::record(
            'admin_document.created',
            "Document '{$document->title}' créé (réponse requise : " . ($document->requires_response ? 'oui' : 'non') . ').',
            $document
        );

        return response()->json([
            'message' => 'Document créé. Uploadez maintenant le fichier PDF.',
            'data' => $document,
        ], 201);
    }

    /**
     * Détail d'un document avec la liste complète des assignations.
     *
     * GET /v1/admin/documents/{document}
     */
    public function show(AdminDocument $document): JsonResponse
    {
        $document->load([
            'creator:id,first_name,last_name',
            'assignments.user:id,first_name,last_name,email',
            'assignments.reviewer:id,first_name,last_name',
        ]);

        return response()->json(['data' => $document]);
    }

    /**
     * Modifier les métadonnées d'un document.
     *
     * PUT /v1/admin/documents/{document}
     */
    public function update(Request $request, AdminDocument $document): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'requires_response' => ['sometimes', 'boolean'],
        ]);

        $document->update($data);

        AuditLog::record('admin_document.updated', "Document '{$document->title}' modifié.", $document);

        return response()->json([
            'message' => 'Document modifié avec succès.',
            'data' => $document->fresh(),
        ]);
    }

    /**
     * Uploader le fichier PDF d'un document (endpoint séparé).
     *
     * POST /v1/admin/documents/{document}/file
     */
    public function uploadFile(Request $request, AdminDocument $document): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
        ]);

        // Supprimer l'ancien fichier s'il existe
        if ($document->file_path) {
            Storage::disk('public')->delete($document->file_path);
        }

        $path = $request->file('file')->store('admin-documents', 'public');
        $document->update(['file_path' => $path]);

        AuditLog::record(
            'admin_document.file_uploaded',
            "Fichier PDF du document '{$document->title}' uploadé.",
            $document
        );

        return response()->json([
            'message' => 'Fichier uploadé avec succès.',
            'data' => ['file_path' => Storage::url($path)],
        ]);
    }

    /**
     * Supprimer un document et ses assignations.
     *
     * DELETE /v1/admin/documents/{document}
     */
    public function destroy(AdminDocument $document): JsonResponse
    {
        // Supprimer le fichier physique
        if ($document->file_path) {
            Storage::disk('public')->delete($document->file_path);
        }

        AuditLog::record('admin_document.deleted', "Document '{$document->title}' supprimé.", $document);
        $document->delete();

        return response()->json(['message' => 'Document supprimé avec succès.']);
    }
}
