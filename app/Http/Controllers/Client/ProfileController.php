<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * ProfileController (Client) — Gestion du profil personnel
 *
 * Convention :
 *   PUT  /profile        → Données textuelles uniquement
 *   POST /profile/avatar → Upload photo de profil (endpoint séparé)
 */
class ProfileController extends Controller
{
    /**
     * Modifier ses informations personnelles.
     *
     * PUT /v1/client/profile
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name'  => ['sometimes', 'string', 'max:100'],
            'phone'      => ['sometimes', 'string', 'unique:users,phone,' . $user->id],
        ]);

        $user->update($data);

        return response()->json([
            'message' => 'Profil mis à jour avec succès.',
            'data'    => [
                'id'         => $user->id,
                'first_name' => $user->first_name,
                'last_name'  => $user->last_name,
                'email'      => $user->email,
                'phone'      => $user->phone,
            ],
        ]);
    }

    /**
     * Uploader une photo de profil (endpoint séparé des données).
     *
     * POST /v1/client/profile/avatar
     */
    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $user = $request->user();

        // Supprimer l'ancien avatar si existant
        if ($user->avatar) {
            Storage::disk('public')->delete($user->avatar);
        }

        $path = $request->file('avatar')->store("avatars/{$user->id}", 'public');
        $user->update(['avatar' => $path]);

        return response()->json([
            'message'    => 'Photo de profil mise à jour.',
            'avatar_url' => Storage::url($path),
        ]);
    }
}
