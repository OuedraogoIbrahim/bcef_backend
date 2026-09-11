<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * CompanyController — Gestion du profil entreprise d'un fournisseur
 *
 * Convention : Données textuelles et logo sont deux endpoints distincts.
 * POST /v1/admin/users/{user}/company        → données uniquement
 * POST /v1/admin/users/{user}/company/logo   → upload du logo
 */
class CompanyController extends Controller
{
    /** GET /v1/admin/users/{user}/company */
    public function show(User $user): JsonResponse
    {
        $company = $user->company;

        if (! $company) {
            return response()->json(['message' => 'Aucun profil entreprise trouvé.'], 404);
        }

        return response()->json(['data' => $company]);
    }

    /** POST /v1/admin/users/{user}/company */
    public function store(Request $request, User $user): JsonResponse
    {
        if ($user->company) {
            return response()->json(['message' => 'Un profil entreprise existe déjà. Utilisez PUT pour le modifier.'], 422);
        }

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:200'],
            'email' => ['nullable', 'email'],
            'contact_1' => ['required', 'string', 'max:20'],
            'contact_2' => ['nullable', 'string', 'max:20'],
            'whatsapp_contact' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        $company = $user->company()->create($data);

        AuditLog::record(
            'company.created',
            "Profil entreprise '{$company->company_name}' créé pour {$user->first_name} {$user->last_name}.",
            $company
        );

        return response()->json([
            'message' => 'Profil entreprise créé avec succès.',
            'data' => $company,
        ], 201);
    }

    /** PUT /v1/admin/users/{user}/company */
    public function update(Request $request, User $user): JsonResponse
    {
        $company = $user->company;

        if (! $company) {
            return response()->json(['message' => 'Aucun profil entreprise trouvé.'], 404);
        }

        $data = $request->validate([
            'company_name' => ['sometimes', 'string', 'max:200'],
            'email' => ['nullable', 'email'],
            'contact_1' => ['sometimes', 'string', 'max:20'],
            'contact_2' => ['nullable', 'string', 'max:20'],
            'whatsapp_contact' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);

        $company->update($data);

        AuditLog::record('company.updated', "Profil entreprise '{$company->company_name}' modifié.", $company);

        return response()->json([
            'message' => 'Profil entreprise modifié avec succès.',
            'data' => $company->fresh(),
        ]);
    }

    /**
     * Upload du logo de l'entreprise (endpoint séparé des données).
     *
     * POST /v1/admin/users/{user}/company/logo
     */
    public function uploadLogo(Request $request, User $user): JsonResponse
    {
        $company = $user->company;

        if (! $company) {
            return response()->json(['message' => 'Aucun profil entreprise trouvé.'], 404);
        }

        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        // Supprimer l'ancien logo si existant
        if ($company->logo) {
            Storage::disk('public')->delete($company->logo);
        }

        $path = $request->file('logo')->store('companies/logos', 'public');
        $company->update(['logo' => $path]);

        AuditLog::record('company.logo_updated', "Logo de '{$company->company_name}' mis à jour.", $company);

        return response()->json([
            'message' => 'Logo mis à jour avec succès.',
            'data' => ['logo' => Storage::url($path)],
        ]);
    }
}
