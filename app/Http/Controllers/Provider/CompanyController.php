<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * CompanyController (Provider) — Gestion du profil entreprise par le fournisseur
 *
 * Convention :
 *   POST /company      → Données textuelles uniquement
 *   POST /company/logo → Upload du logo (endpoint séparé)
 */
class CompanyController extends Controller
{
    /**
     * Voir son propre profil entreprise.
     *
     * GET /v1/provider/company
     */
    public function show(Request $request): JsonResponse
    {
        $company = $request->user()->company;

        if (! $company) {
            return response()->json([
                'message' => 'Profil entreprise non encore créé.',
                'data'    => null,
            ]);
        }

        return response()->json(['data' => $company]);
    }

    /**
     * Créer son profil entreprise (données textuelles uniquement).
     *
     * POST /v1/provider/company
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->company) {
            return response()->json([
                'message' => 'Profil entreprise déjà créé. Utilisez PUT pour le modifier.',
            ], 422);
        }

        $data = $request->validate([
            'company_name'     => ['required', 'string', 'max:200'],
            'email'            => ['nullable', 'email'],
            'contact_1'        => ['required', 'string', 'max:20'],
            'contact_2'        => ['nullable', 'string', 'max:20'],
            'whatsapp_contact' => ['nullable', 'string', 'max:20'],
            'address'          => ['nullable', 'string'],
            'city'             => ['nullable', 'string', 'max:100'],
            'description'      => ['nullable', 'string'],
        ]);

        $company = $user->company()->create($data);

        AuditLog::record(
            'company.created',
            "Fournisseur {$user->first_name} {$user->last_name} a créé son profil entreprise '{$company->company_name}'.",
            $company
        );

        return response()->json([
            'message' => 'Profil entreprise créé avec succès.',
            'data'    => $company,
        ], 201);
    }

    /**
     * Modifier son profil entreprise.
     *
     * PUT /v1/provider/company
     */
    public function update(Request $request): JsonResponse
    {
        $user    = $request->user();
        $company = $user->company;

        if (! $company) {
            return response()->json(['message' => 'Profil entreprise non encore créé.'], 404);
        }

        $data = $request->validate([
            'company_name'     => ['sometimes', 'string', 'max:200'],
            'email'            => ['nullable', 'email'],
            'contact_1'        => ['sometimes', 'string', 'max:20'],
            'contact_2'        => ['nullable', 'string', 'max:20'],
            'whatsapp_contact' => ['nullable', 'string', 'max:20'],
            'address'          => ['nullable', 'string'],
            'city'             => ['nullable', 'string', 'max:100'],
            'description'      => ['nullable', 'string'],
        ]);

        $company->update($data);

        AuditLog::record('company.updated', "Profil entreprise '{$company->company_name}' modifié par le fournisseur.", $company);

        return response()->json([
            'message' => 'Profil entreprise modifié avec succès.',
            'data'    => $company->fresh(),
        ]);
    }

    /**
     * Uploader le logo de l'entreprise (endpoint séparé).
     *
     * POST /v1/provider/company/logo
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        $user    = $request->user();
        $company = $user->company;

        if (! $company) {
            return response()->json(['message' => 'Créez d\'abord votre profil entreprise.'], 404);
        }

        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if ($company->logo) {
            Storage::disk('public')->delete($company->logo);
        }

        $path = $request->file('logo')->store('companies/logos', 'public');
        $company->update(['logo' => $path]);

        return response()->json([
            'message' => 'Logo mis à jour avec succès.',
            'data'    => ['logo_url' => Storage::url($path)],
        ]);
    }
}
