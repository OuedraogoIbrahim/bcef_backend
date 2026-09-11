<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PublicationRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PublicationRateController — Grille tarifaire des publications
 *
 * Définit les frais de publication par type de rôle fournisseur.
 */
class PublicationRateController extends Controller
{
    /** GET /v1/admin/publication-rates */
    public function index(): JsonResponse
    {
        $rates = PublicationRate::with('role:id,name,slug')
            ->orderBy('role_id')
            ->get();

        return response()->json(['data' => $rates]);
    }

    /** PUT /v1/admin/publication-rates/{rate} */
    public function update(Request $request, PublicationRate $rate): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
        ]);

        $rate->update([
            'amount' => $data['amount'],
        ]);

        AuditLog::record('publication_rate.updated', "Tarif de publication modifié : {$data['amount']} {$rate->currency}.", $rate);

        return response()->json([
            'message' => 'Tarif modifié avec succès.',
            'data' => $rate->fresh('role'),
        ]);
    }
}

