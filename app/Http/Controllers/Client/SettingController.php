<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

/**
 * SettingController (Client) — Paramètres publics
 *
 * Retourne les réglages publics de la plateforme (nom, logo, contacts support, devise).
 */
class SettingController extends Controller
{
    /**
     * Obtenir les paramètres publics de la plateforme.
     *
     * GET /v1/client/settings
     */
    public function index(): JsonResponse
    {
        $settings = Setting::all()->mapWithKeys(function ($item) {
            return [$item->key => $item->typed_value];
        });

        return response()->json(['data' => $settings]);
    }
}
