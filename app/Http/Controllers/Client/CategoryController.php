<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

/**
 * CategoryController (Client) — Catégories publiques
 *
 * Retourne les catégories actives pour alimenter les filtres du catalogue côté front.
 */
class CategoryController extends Controller
{
    /**
     * Lister toutes les catégories actives.
     *
     * GET /v1/client/categories
     */
    public function index(): JsonResponse
    {
        $categories = Category::where('is_active', true)
            ->withCount(['listings' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'type', 'description']);

        return response()->json(['data' => $categories]);
    }
}
