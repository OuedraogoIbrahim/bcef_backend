<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SettingController — Gestion des paramètres système
 *
 * Les paramètres clé/valeur permettent de configurer dynamiquement la plateforme
 * sans redéploiement (ex: activer/désactiver la passerelle Orange Money, tarifs, etc.)
 */
class SettingController extends Controller
{
    /**
     * Lister tous les paramètres système.
     *
     * GET /v1/admin/settings
     */
    public function index(): JsonResponse
    {
        $settings = Setting::orderBy('key')->get();

        return response()->json([
            'data' => $settings,
        ]);
    }

    /**
     * Mettre à jour la valeur d'un paramètre par sa clé unique.
     *
     * PUT /v1/admin/settings/{key}
     */
    public function update(Request $request, string $key): JsonResponse
    {
        $request->validate([
            'value' => ['nullable'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]);

        $setting = Setting::where('key', $key)->firstOrFail();

        $oldValue = $setting->value;

        $setting->update([
            'value' => $request->value,
            'description' => $request->description ?? $setting->description,
        ]);

        AuditLog::record(
            action: 'setting.updated',
            description: "Paramètre système '{$key}' modifié.",
            auditable: $setting,
            oldValues: ['value' => $oldValue],
            newValues: ['value' => $request->value]
        );

        return response()->json([
            'message' => 'Paramètre mis à jour avec succès.',
            'data' => $setting->fresh(),
        ]);
    }
}
