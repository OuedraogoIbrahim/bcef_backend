<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * CategoryController — Gestion des catégories du catalogue
 *
 * Structure plate sans sous-catégories.
 * Chaque catégorie peut être activée/désactivée indépendamment.
 */
class CategoryController extends Controller
{
    /** GET /v1/admin/categories */
    public function index(Request $request): JsonResponse
    {
        $query = Category::withCount('listings');

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return response()->json(['data' => $query->orderBy('name')->get()]);
    }

    /** POST /v1/admin/categories */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'unique:categories,slug'],
            'description' => ['nullable', 'string'],
            'type' => ['required', 'in:product,service,rental'],
        ]);

        // Générer le slug automatiquement si non fourni
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);
        $data['is_active'] = true;

        $category = Category::create($data);

        AuditLog::record('category.created', "Catégorie '{$category->name}' créée.", $category);

        return response()->json([
            'message' => 'Catégorie créée avec succès.',
            'data' => $category,
        ], 201);
    }

    /** GET /v1/admin/categories/{category} */
    public function show(Category $category): JsonResponse
    {
        $category->loadCount('listings');

        return response()->json(['data' => $category]);
    }

    /** PUT /v1/admin/categories/{category} */
    public function update(Request $request, Category $category): JsonResponse
    {
        if ($category->is_system) {
            return response()->json([
                'message' => 'Les catégories système ne peuvent pas être modifiées.',
            ], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'slug' => ['sometimes', 'string', 'unique:categories,slug,' . $category->id],
            'description' => ['nullable', 'string'],
            'type' => ['sometimes', 'in:product,service,rental'],
        ]);

        $category->update($data);

        AuditLog::record('category.updated', "Catégorie '{$category->name}' modifiée.", $category);

        return response()->json([
            'message' => 'Catégorie modifiée avec succès.',
            'data' => $category->fresh(),
        ]);
    }

    /**
     * Activer ou désactiver une catégorie.
     *
     * PATCH /v1/admin/categories/{category}/toggle-active
     */
    public function toggleActive(Category $category): JsonResponse
    {
        $category->update(['is_active' => ! $category->is_active]);
        $state = $category->is_active ? 'activée' : 'désactivée';

        AuditLog::record('category.toggled', "Catégorie '{$category->name}' {$state}.", $category);

        return response()->json([
            'message' => "Catégorie {$state} avec succès.",
            'data' => ['is_active' => $category->is_active],
        ]);
    }

    /** DELETE /v1/admin/categories/{category} */
    public function destroy(Category $category): JsonResponse
    {
        if ($category->is_system) {
            return response()->json([
                'message' => 'Les catégories système ne peuvent pas être supprimées.',
            ], 403);
        }

        if ($category->listings()->count() > 0) {
            return response()->json([
                'message' => 'Impossible de supprimer une catégorie qui contient des annonces.',
            ], 422);
        }

        AuditLog::record('category.deleted', "Catégorie '{$category->name}' supprimée.", $category);
        $category->delete();

        return response()->json(['message' => 'Catégorie supprimée avec succès.']);
    }
}
