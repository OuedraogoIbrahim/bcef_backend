<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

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
     * Uploader le logo officiel de la plateforme.
     *
     * POST /v1/admin/settings/logo
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ]);

        $setting = Setting::firstOrCreate(
            ['key' => 'logo'],
            [
                'description' => "Logo officiel de l'entreprise",
                'type'        => 'string',
            ]
        );

        $oldPath = $setting->value;
        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        $path = $request->file('logo')->store('platform', 'public');
        $setting->update(['value' => $path]);

        AuditLog::record(
            action: 'setting.logo_uploaded',
            description: "Logo officiel de la plateforme mis à jour ({$path}).",
            auditable: $setting
        );

        return response()->json([
            'message'  => 'Logo mis à jour avec succès.',
            'data'     => $setting->fresh(),
            'logo_url' => Storage::disk('public')->url($path),
        ]);
    }

    /**
     * Supprimer le logo officiel de la plateforme.
     *
     * DELETE /v1/admin/settings/logo
     */
    public function deleteLogo(): JsonResponse
    {
        $setting = Setting::where('key', 'logo')->first();

        if ($setting) {
            if ($setting->value && Storage::disk('public')->exists($setting->value)) {
                Storage::disk('public')->delete($setting->value);
            }
            $setting->update(['value' => '']);

            AuditLog::record(
                action: 'setting.logo_deleted',
                description: 'Logo officiel de la plateforme supprimé.',
                auditable: $setting
            );
        }

        return response()->json([
            'message' => 'Logo supprimé avec succès.',
            'data'    => $setting?->fresh(),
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
