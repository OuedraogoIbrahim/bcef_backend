<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Support\ProviderCategoryAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CategoryController (Provider) — Catégories ouvertes à son activité
 *
 * Le catalogue client (`/v1/client/categories`) renvoie toutes les catégories
 * actives ; le formulaire d'annonce, lui, ne doit proposer que celles que le
 * rôle du fournisseur autorise. Servir la liste depuis le serveur évite de
 * dupliquer la correspondance rôle → catégorie côté front, où elle finirait par
 * diverger de la règle appliquée à la validation.
 */
class CategoryController extends Controller
{
    /**
     * Lister les catégories dans lesquelles le fournisseur peut publier.
     *
     * GET /v1/provider/categories
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ProviderCategoryAccess::categoriesFor($request->user())->values(),
        ]);
    }
}
