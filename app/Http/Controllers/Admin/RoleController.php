<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RoleController — Gestion des Rôles RBAC
 *
 * Permet de créer, modifier, supprimer des rôles et d'assigner
 * dynamiquement des permissions à chaque rôle.
 */
class RoleController extends Controller
{
    /** GET /v1/admin/roles */
    public function index(): JsonResponse
    {
        $roles = Role::withCount('users')->with('permissions')->get();

        return response()->json(['data' => $roles]);
    }

    /** POST /v1/admin/roles */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', 'unique:roles,slug'],
            'description' => ['nullable', 'string'],
        ]);

        $role = Role::create($data);

        AuditLog::record('role.created', "Rôle '{$role->name}' créé.", $role);

        return response()->json([
            'message' => 'Rôle créé avec succès.',
            'data' => $role,
        ], 201);
    }

    /** GET /v1/admin/roles/{role} */
    public function show(Role $role): JsonResponse
    {
        $role->load('permissions');
        $role->loadCount('users');

        return response()->json(['data' => $role]);
    }

    /** PUT /v1/admin/roles/{role} */
    public function update(Request $request, Role $role): JsonResponse
    {
        if ($role->isSystem()) {
            return response()->json([
                'message' => 'Les rôles système ne peuvent pas être modifiés.',
            ], 422);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'slug' => ['sometimes', 'string', 'max:100', 'unique:roles,slug,' . $role->id],
            'description' => ['nullable', 'string'],
        ]);

        $role->update($data);

        AuditLog::record('role.updated', "Rôle '{$role->name}' modifié.", $role);

        return response()->json([
            'message' => 'Rôle modifié avec succès.',
            'data' => $role->fresh('permissions'),
        ]);
    }

    /** DELETE /v1/admin/roles/{role} */
    public function destroy(Role $role): JsonResponse
    {
        if ($role->isSystem()) {
            return response()->json([
                'message' => 'Les rôles système ne peuvent pas être supprimés.',
            ], 422);
        }

        AuditLog::record('role.deleted', "Rôle '{$role->name}' supprimé.", $role);
        $role->delete();

        return response()->json(['message' => 'Rôle supprimé avec succès.']);
    }

    /**
     * Synchroniser les permissions d'un rôle.
     * Remplace entièrement les permissions actuelles par celles fournies.
     *
     * POST /v1/admin/roles/{role}/permissions
     */
    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        if ($role->isSystem()) {
            return response()->json([
                'message' => 'Les permissions des rôles système ne peuvent pas être modifiées.',
            ], 422);
        }

        $request->validate([
            'permission_ids' => ['required', 'array'],
            'permission_ids.*' => ['exists:permissions,id'],
        ]);

        $role->permissions()->sync($request->permission_ids);

        AuditLog::record(
            'role.permissions_synced',
            "Permissions du rôle '{$role->name}' synchronisées (" . count($request->permission_ids) . " permissions).",
            $role
        );

        return response()->json([
            'message' => 'Permissions synchronisées avec succès.',
            'data' => $role->fresh('permissions'),
        ]);
    }
}
