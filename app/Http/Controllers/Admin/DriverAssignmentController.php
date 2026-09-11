<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DriverAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DriverAssignmentController — Affectations des chauffeurs
 *
 * Deux types d'affectations :
 * - rental_mission : Chauffeur affecté à une location de véhicule
 * - company_hiring  : Chauffeur mis à disposition d'une entreprise cliente
 */
class DriverAssignmentController extends Controller
{
    /** GET /v1/admin/driver-assignments */
    public function index(Request $request): JsonResponse
    {
        $query = DriverAssignment::with([
            'driver:id,first_name,last_name,phone,license_types,deleted_at',
            'client:id,first_name,last_name,email,phone,deleted_at',
            'listing:id,title,category_id,deleted_at',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('assignment_type')) {
            $query->where('assignment_type', $request->assignment_type);
        }

        if ($request->filled('driver_id')) {
            $query->where('driver_id', $request->driver_id);
        }

        return response()->json($query->latest()->paginate($request->per_page ?? 20));
    }

    /** POST /v1/admin/driver-assignments */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'driver_id' => ['required', 'exists:drivers,id'],
            'client_id' => ['required', 'exists:users,id'],
            'listing_id' => ['nullable', 'exists:listings,id'],
            'assignment_type' => ['required', 'in:rental_mission,company_hiring'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['nullable', 'date', 'after:start_date'],
            'internal_notes' => ['nullable', 'string'],
        ]);

        $assignment = DriverAssignment::create($data);

        // Mettre à jour le statut du chauffeur
        $assignment->driver?->update(['status' => 'on_mission']);

        AuditLog::record(
            'driver_assignment.created',
            "Chauffeur #{$data['driver_id']} affecté au client #{$data['client_id']} ({$data['assignment_type']}).",
            $assignment
        );

        return response()->json([
            'message' => 'Affectation créée avec succès.',
            'data' => $assignment->load('driver', 'client', 'listing'),
        ], 201);
    }

    /** GET /v1/admin/driver-assignments/{assignment} */
    public function show(DriverAssignment $assignment): JsonResponse
    {
        $assignment->load('driver', 'client', 'listing.category');

        return response()->json(['data' => $assignment]);
    }

    /** PUT /v1/admin/driver-assignments/{assignment} */
    public function update(Request $request, DriverAssignment $assignment): JsonResponse
    {
        $data = $request->validate([
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['nullable', 'date', 'after:start_date'],
            'internal_notes' => ['nullable', 'string'],
        ]);

        $assignment->update($data);

        return response()->json([
            'message' => 'Affectation modifiée avec succès.',
            'data' => $assignment->fresh('driver', 'client'),
        ]);
    }

    /**
     * Mettre à jour le statut d'une affectation.
     * Lorsque completed ou cancelled, le chauffeur repasse à "available".
     *
     * PATCH /v1/admin/driver-assignments/{assignment}/status
     */
    public function updateStatus(Request $request, DriverAssignment $assignment): JsonResponse
    {
        $request->validate([
            'status' => ['required', 'in:planned,in_progress,completed,cancelled'],
        ]);

        $previousStatus = $assignment->status;
        $assignment->update(['status' => $request->status]);

        // Libérer le chauffeur si la mission est terminée ou annulée
        if (in_array($request->status, ['completed', 'cancelled'])) {
            $assignment->driver?->update(['status' => 'available']);
        }

        AuditLog::record(
            'driver_assignment.status_changed',
            "Affectation #{$assignment->id} : statut {$previousStatus} → {$request->status}.",
            $assignment
        );

        return response()->json([
            'message' => 'Statut de l\'affectation mis à jour.',
            'data' => ['status' => $assignment->status],
        ]);
    }
}
