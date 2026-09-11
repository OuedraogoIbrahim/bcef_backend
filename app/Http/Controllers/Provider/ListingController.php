<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Listing;
use App\Models\ListingImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ListingController (Provider) — Gestion des annonces par le fournisseur
 *
 * Règles métier :
 *   - Création → statut automatique : pending_validation
 *   - Modification / Suppression : uniquement si statut draft ou rejected
 *   - Images : endpoint séparé des données
 *
 * Le fournisseur ne voit QUE ses propres annonces.
 */
class ListingController extends Controller
{
    /**
     * Lister ses propres annonces avec filtres.
     *
     * GET /v1/provider/listings?status=pending_validation
     */
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()
            ->listings()
            ->with(['category:id,name,slug', 'images'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate($request->per_page ?? 15));
    }

    /**
     * Créer une nouvelle annonce.
     * Statut initial : pending_validation (en attente de validation admin).
     * Les images sont uploadées séparément.
     *
     * POST /v1/provider/listings
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'category_id'   => ['required', 'exists:categories,id'],
            'title'         => ['required', 'string', 'max:200'],
            'description'   => ['required', 'string'],
            'price'         => ['required', 'numeric', 'min:0'],
            'price_period'  => ['required', 'in:fixed,per_day,per_trip,estimate'],
            // Spécifique Transport
            'origin'        => ['nullable', 'string', 'max:150'],
            'destination'   => ['nullable', 'string', 'max:150'],
            'cargo_type'    => ['nullable', 'string', 'max:100'],
            // Attributs techniques libres (marque, modèle, année...)
            'attributes'    => ['nullable', 'array'],
        ]);

        $listing = $user->listings()->create([
            ...$data,
            'slug'   => Str::slug($data['title']) . '-' . Str::random(6),
            'status' => 'pending_validation',
        ]);

        AuditLog::record(
            'listing.created',
            "Fournisseur {$user->first_name} {$user->last_name} a créé l'annonce '{$listing->title}'.",
            $listing
        );

        return response()->json([
            'message' => 'Annonce créée et soumise pour validation. L\'administrateur va examiner votre annonce.',
            'data'    => $listing->load('category'),
        ], 201);
    }

    /**
     * Détail d'une de ses annonces.
     *
     * GET /v1/provider/listings/{listing}
     */
    public function show(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwnership($request, $listing);

        $listing->load(['category', 'images', 'payments']);

        return response()->json(['data' => $listing]);
    }

    /**
     * Modifier une annonce (uniquement si draft ou rejected).
     *
     * PUT /v1/provider/listings/{listing}
     */
    public function update(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwnership($request, $listing);

        if (! in_array($listing->status, ['draft', 'rejected'])) {
            return response()->json([
                'message' => 'Vous ne pouvez modifier que les annonces en brouillon ou rejetées.',
                'current_status' => $listing->status,
            ], 422);
        }

        $data = $request->validate([
            'category_id'  => ['sometimes', 'exists:categories,id'],
            'title'        => ['sometimes', 'string', 'max:200'],
            'description'  => ['sometimes', 'string'],
            'price'        => ['sometimes', 'numeric', 'min:0'],
            'price_period' => ['sometimes', 'in:fixed,per_day,per_trip,estimate'],
            'origin'       => ['nullable', 'string', 'max:150'],
            'destination'  => ['nullable', 'string', 'max:150'],
            'cargo_type'   => ['nullable', 'string', 'max:100'],
            'attributes'   => ['nullable', 'array'],
        ]);

        // Si une annonce rejetée est modifiée, elle repasse en pending_validation
        if ($listing->status === 'rejected') {
            $data['status'] = 'pending_validation';
            $data['rejection_reason'] = null;
        }

        $listing->update($data);

        AuditLog::record(
            'listing.updated',
            "Fournisseur {$request->user()->first_name} a modifié l'annonce '{$listing->title}'.",
            $listing
        );

        return response()->json([
            'message' => 'Annonce modifiée.' . ($data['status'] ?? '' === 'pending_validation' ? ' Soumise de nouveau pour validation.' : ''),
            'data'    => $listing->fresh('category'),
        ]);
    }

    /**
     * Supprimer une annonce (uniquement si draft ou rejected).
     *
     * DELETE /v1/provider/listings/{listing}
     */
    public function destroy(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwnership($request, $listing);

        if (! in_array($listing->status, ['draft', 'rejected'])) {
            return response()->json([
                'message' => 'Seules les annonces en brouillon ou rejetées peuvent être supprimées.',
            ], 422);
        }

        AuditLog::record('listing.deleted', "Fournisseur {$request->user()->first_name} a supprimé l'annonce '{$listing->title}'.", $listing);
        $listing->delete();

        return response()->json(['message' => 'Annonce supprimée avec succès.']);
    }

    /**
     * Uploader des images pour une annonce (endpoint séparé).
     *
     * POST /v1/provider/listings/{listing}/images
     */
    public function uploadImages(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwnership($request, $listing);

        $request->validate([
            'images'        => ['required', 'array', 'min:1', 'max:10'],
            'images.*'      => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'primary_index' => ['nullable', 'integer', 'min:0'],
        ]);

        $primaryIndex   = $request->input('primary_index', 0);
        $isPrimarySet   = $listing->images()->where('is_primary', true)->exists();
        $sortStart      = ($listing->images()->max('sort_order') ?? 0) + 1;
        $uploadedImages = [];

        foreach ($request->file('images') as $index => $file) {
            $path  = $file->store("listings/{$listing->id}", 'public');
            $image = $listing->images()->create([
                'image_path' => $path,
                'is_primary' => (! $isPrimarySet && $index === $primaryIndex),
                'sort_order' => $sortStart + $index,
            ]);

            if (! $isPrimarySet && $index === $primaryIndex) {
                $isPrimarySet = true;
            }

            $uploadedImages[] = $image;
        }

        return response()->json([
            'message' => count($uploadedImages) . ' image(s) uploadée(s) avec succès.',
            'data'    => $uploadedImages,
        ], 201);
    }

    /**
     * Supprimer une image d'une annonce.
     *
     * DELETE /v1/provider/listings/{listing}/images/{image}
     */
    public function deleteImage(Request $request, Listing $listing, ListingImage $image): JsonResponse
    {
        $this->authorizeOwnership($request, $listing);

        if ($image->listing_id !== $listing->id) {
            return response()->json(['message' => 'Image non trouvée pour cette annonce.'], 404);
        }

        Storage::disk('public')->delete($image->image_path);
        $image->delete();

        return response()->json(['message' => 'Image supprimée avec succès.']);
    }

    /**
     * S'assurer que l'annonce appartient bien au fournisseur connecté.
     */
    private function authorizeOwnership(Request $request, Listing $listing): void
    {
        if ($listing->user_id !== $request->user()->id) {
            abort(403, 'Accès refusé. Cette annonce ne vous appartient pas.');
        }
    }
}
