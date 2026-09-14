<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PermissionController — Gestion des Permissions RBAC
 */
class PermissionController extends Controller
{
    /** GET /v1/admin/permissions */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Permission::orderBy('slug')->get()]);
    }

    /** POST /v1/admin/permissions */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:100', 'unique:permissions,slug'],
        ]);

        $permission = Permission::create($data);

        AuditLog::record('permission.created', "Permission '{$permission->slug}' créée.", $permission);

        return response()->json([
            'message' => 'Permission créée avec succès.',
            'data' => $permission,
        ], 201);
    }

    /** PUT /v1/admin/permissions/{permission} */
    public function update(Request $request, Permission $permission): JsonResponse
    {
        return response()->json([
            'message' => 'Les permissions système ne peuvent pas être modifiées.',
        ], 422);
    }

    /** DELETE /v1/admin/permissions/{permission} */
    public function destroy(Permission $permission): JsonResponse
    {
        return response()->json([
            'message' => 'Les permissions système ne peuvent pas être supprimées.',
        ], 422);
    }
}
