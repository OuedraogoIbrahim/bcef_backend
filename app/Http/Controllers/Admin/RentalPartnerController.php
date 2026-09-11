<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\RentalPartner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RentalPartnerController — Partenaires propriétaires de véhicules de location
 *
 * Ces partenaires ne se connectent pas à la plateforme.
 * L'admin gère leurs informations en interne pour associer
 * les annonces de location à leur vrai propriétaire.
 */
class RentalPartnerController extends Controller
{
    /** GET /v1/admin/rental-partners */
    public function index(Request $request): JsonResponse
    {
        $query = RentalPartner::withCount('listings');

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json(['data' => $query->orderBy('name')->get()]);
    }

    /** POST /v1/admin/rental-partners */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'contact_1' => ['nullable', 'string', 'max:50'],
            'contact_2' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'internal_notes' => ['nullable', 'string'],
        ]);

        $partner = RentalPartner::create($data);

        AuditLog::record('rental_partner.created', "Partenaire locateur '{$partner->name}' créé.", $partner);

        return response()->json([
            'message' => 'Partenaire locateur créé avec succès.',
            'data' => $partner,
        ], 201);
    }

    /** GET /v1/admin/rental-partners/{partner} */
    public function show(RentalPartner $partner): JsonResponse
    {
        $partner->load('listings.category');

        return response()->json(['data' => $partner]);
    }

    /** PUT /v1/admin/rental-partners/{partner} */
    public function update(Request $request, RentalPartner $partner): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'contact_1' => ['nullable', 'string', 'max:50'],
            'contact_2' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'internal_notes' => ['nullable', 'string'],
        ]);

        $partner->update($data);

        AuditLog::record('rental_partner.updated', "Partenaire locateur '{$partner->name}' modifié.", $partner);

        return response()->json([
            'message' => 'Partenaire modifié avec succès.',
            'data' => $partner->fresh(),
        ]);
    }

    /** PATCH /v1/admin/rental-partners/{partner}/toggle-active */
    public function toggleActive(RentalPartner $partner): JsonResponse
    {
        $partner->update(['is_active' => ! $partner->is_active]);
        $state = $partner->is_active ? 'activé' : 'désactivé';

        AuditLog::record('rental_partner.toggled', "Partenaire '{$partner->name}' {$state}.", $partner);

        return response()->json([
            'message' => "Partenaire {$state} avec succès.",
            'data' => ['is_active' => $partner->is_active],
        ]);
    }

    /** DELETE /v1/admin/rental-partners/{partner} */
    public function destroy(RentalPartner $partner): JsonResponse
    {
        if ($partner->listings()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer ce partenaire car des annonces lui sont associées.',
            ], 422);
        }

        AuditLog::record('rental_partner.deleted', "Partenaire locateur '{$partner->name}' supprimé.", $partner);
        $partner->delete();

        return response()->json(['message' => 'Partenaire supprimé avec succès.']);
    }
}
