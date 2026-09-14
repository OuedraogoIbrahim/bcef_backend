<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DriverController — Gestion du pool de chauffeurs BCEF
 */
class DriverController extends Controller
{
    /** GET /v1/admin/drivers */
    public function index(Request $request): JsonResponse
    {
        // Inclure les chauffeurs supprimés (soft-deleted)
        $onlyDeleted = $request->boolean('only_deleted');
        $withDeleted = $request->boolean('with_deleted') || $onlyDeleted;

        $query = Driver::withCount('assignments');

        if ($onlyDeleted) {
            $query->onlyTrashed();
        } elseif ($withDeleted) {
            $query->withTrashed();
        }

        if ($request->filled('status') && !$onlyDeleted) {
            $query->where('status', $request->status);
        }

        // Filtre par type de permis (contenu dans le JSON license_types)
        if ($request->filled('license_type')) {
            $query->whereJsonContains('license_types', $request->license_type);
        }

        // Recherche par nom ou téléphone
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $perPage = $request->per_page ?? 20;

        return response()->json($query->orderBy('last_name')->paginate($perPage));
    }

    /** POST /v1/admin/drivers */
    public function store(Request $request): JsonResponse
    {
        if ($request->has('license_types') && is_array($request->input('license_types'))) {
            $request->merge([
                'license_types' => array_values(array_unique(array_map(function ($val) {
                    return is_string($val) && strlen($val) === 1 ? strtoupper($val) : $val;
                }, $request->input('license_types')))),
            ]);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'license_types' => ['required', 'array', 'min:1'],
            'license_types.*' => ['string', 'in:A,B,C,D,E,F,a,b,c,d,e,f,light,heavy,heavy_machinery'],
            'experience_years' => ['nullable', 'integer', 'min:0'],
            'internal_notes' => ['nullable', 'string'],
        ]);

        $driver = Driver::create($data);

        AuditLog::record(
            'driver.created',
            "Chauffeur {$driver->first_name} {$driver->last_name} ajouté au pool.",
            $driver
        );

        return response()->json([
            'message' => 'Chauffeur créé avec succès.',
            'data' => $driver,
        ], 201);
    }

    /** GET /v1/admin/drivers/{driver} */
    public function show(Driver $driver): JsonResponse
    {
        $driver->load('assignments');

        return response()->json(['data' => $driver]);
    }

    /** PUT /v1/admin/drivers/{driver} */
    public function update(Request $request, Driver $driver): JsonResponse
    {
        if ($request->has('license_types') && is_array($request->input('license_types'))) {
            $request->merge([
                'license_types' => array_values(array_unique(array_map(function ($val) {
                    return is_string($val) && strlen($val) === 1 ? strtoupper($val) : $val;
                }, $request->input('license_types')))),
            ]);
        }

        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'phone' => ['sometimes', 'string', 'max:20'],
            'license_types' => ['sometimes', 'array', 'min:1'],
            'license_types.*' => ['string', 'in:A,B,C,D,E,F,a,b,c,d,e,f,light,heavy,heavy_machinery'],
            'experience_years' => ['nullable', 'integer', 'min:0'],
            'internal_notes' => ['nullable', 'string'],
        ]);

        $driver->update($data);

        AuditLog::record('driver.updated', "Profil du chauffeur {$driver->first_name} {$driver->last_name} modifié.", $driver);

        return response()->json([
            'message' => 'Chauffeur modifié avec succès.',
            'data' => $driver->fresh(),
        ]);
    }

    /**
     * Mettre à jour uniquement le statut du chauffeur.
     *
     * PATCH /v1/admin/drivers/{driver}/status
     */
    public function updateStatus(Request $request, Driver $driver): JsonResponse
    {
        $request->validate([
            'status' => ['required', 'in:available,on_mission,inactive'],
        ]);

        $previousStatus = $driver->status;
        $driver->update(['status' => $request->status]);

        AuditLog::record(
            'driver.status_changed',
            "Statut du chauffeur {$driver->first_name} {$driver->last_name} : {$previousStatus} → {$request->status}.",
            $driver,
            ['status' => $previousStatus],
            ['status' => $request->status]
        );

        return response()->json([
            'message' => 'Statut du chauffeur mis à jour.',
            'data' => ['status' => $driver->status],
        ]);
    }

    /** DELETE /v1/admin/drivers/{driver} */
    public function destroy(Driver $driver): JsonResponse
    {
        AuditLog::record('driver.deleted', "Chauffeur {$driver->first_name} {$driver->last_name} désactivé du pool.", $driver);
        $driver->delete();

        return response()->json(['message' => 'Chauffeur désactivé avec succès.']);
    }

    /**
     * Restaurer un chauffeur soft-deleted.
     *
     * POST /v1/admin/drivers/{driver}/restore
     */
    public function restore(int $id): JsonResponse
    {
        $driver = Driver::withTrashed()->findOrFail($id);

        $driver->restore();

        AuditLog::record('driver.restored', "Chauffeur {$driver->first_name} {$driver->last_name} réactivé.", $driver);

        return response()->json([
            'message' => 'Chauffeur réactivé avec succès.',
            'data'    => $driver->fresh(),
        ]);
    }
}
