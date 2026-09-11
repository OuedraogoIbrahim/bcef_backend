<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AuditLogController — Journal d'audit (Lecture seule)
 *
 * Permet à l'Admin Général de tracer et consulter toutes les actions
 * sensibles effectuées sur la plateforme (qui, quoi, quand, depuis où).
 *
 * GET /v1/admin/audit-logs
 */
class AuditLogController extends Controller
{
    /**
     * Lister les entrées du journal d'audit avec filtres.
     *
     * GET /v1/admin/audit-logs
     * Paramètres : action, user_id, auditable_type, date_from, date_to, per_page
     */
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::with('user:id,first_name,last_name,email')
            ->latest('created_at');

        // Filtre par type d'action (ex: user.created, kyc.approved, payment.confirmed_manual)
        if ($request->filled('action')) {
            $query->where('action', 'like', "%{$request->action}%");
        }

        // Filtre par utilisateur auteur de l'action
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Filtre par type de modèle ciblé (ex: App\Models\Listing)
        if ($request->filled('auditable_type')) {
            $query->where('auditable_type', 'like', "%{$request->auditable_type}%");
        }

        // Filtre par plage de dates
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        return response()->json($query->paginate($request->per_page ?? 30));
    }

    /**
     * Détail d'une entrée d'audit.
     * Inclut les anciennes et nouvelles valeurs si enregistrées.
     *
     * GET /v1/admin/audit-logs/{log}
     */
    public function show(AuditLog $log): JsonResponse
    {
        $log->load('user:id,first_name,last_name,email');

        return response()->json(['data' => $log]);
    }
}
