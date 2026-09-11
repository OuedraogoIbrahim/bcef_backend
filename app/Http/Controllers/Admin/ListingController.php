<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Payment;
use App\Models\PublicationRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ListingController — Gestion complète des annonces
 *
 * Convention Fichiers :
 *   POST /listings          → Données textuelles uniquement
 *   POST /listings/{id}/images → Upload des images (endpoint séparé)
 *
 * Cycle de vie :
 *   pending_validation → approved (awaiting_payment) → published
 *                     → rejected
 */
class ListingController extends Controller
{
    /**
     * Lister toutes les annonces avec filtres.
     *
     * GET /v1/admin/listings
     * Paramètres : status, category_id, user_id, per_page
     */
    public function index(Request $request): JsonResponse
    {
        $query = Listing::with([
            'user:id,first_name,last_name',
            'category:id,name,slug,type',
            'rentalPartner:id,name',
            'images',
        ])->withTrashed($request->boolean('with_deleted'));

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('rental_partner_id')) {
            $query->where('rental_partner_id', $request->rental_partner_id);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $listings = $query->latest()->paginate($request->per_page ?? 20);

        return response()->json($listings);
    }

    /**
     * Créer une annonce de location (admin uniquement).
     * Les données textuelles sont soumises ici.
     * Les images sont uploadées via POST /listings/{id}/images
     *
     * POST /v1/admin/listings
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'rental_partner_id' => ['nullable', 'exists:rental_partners,id'],
            'owner_type' => ['required_with:rental_partner_id', 'in:bcef,partner'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'price_period' => ['required', 'in:fixed,per_day,per_trip,estimate'],
            // Champs spécifiques Transport
            'origin' => ['nullable', 'string', 'max:150'],
            'destination' => ['nullable', 'string', 'max:150'],
            'cargo_type' => ['nullable', 'string', 'max:100'],
            // Attributs techniques dynamiques
            'attributes' => ['nullable', 'array'],
        ]);

        $data['slug'] = Str::slug($data['title']) . '-' . Str::random(6);
        $data['status'] = 'published'; // Les annonces admin sont publiées directement
        $data['published_at'] = now();

        $listing = Listing::create($data);

        AuditLog::record('listing.created', "Annonce '{$listing->title}' créée par l'admin.", $listing);

        return response()->json([
            'message' => 'Annonce créée avec succès.',
            'data' => $listing->load('category', 'rentalPartner'),
        ], 201);
    }

    /** GET /v1/admin/listings/{listing} */
    public function show(Listing $listing): JsonResponse
    {
        $listing->load([
            'user.company',
            'category',
            'rentalPartner',
            'images',
            'payments',
        ]);

        return response()->json(['data' => $listing]);
    }

    /** PUT /v1/admin/listings/{listing} */
    public function update(Request $request, Listing $listing): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'string'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'price_period' => ['sometimes', 'in:fixed,per_day,per_trip,estimate'],
            'rental_partner_id' => ['nullable', 'exists:rental_partners,id'],
            'owner_type' => ['nullable', 'in:bcef,partner'],
            'origin' => ['nullable', 'string'],
            'destination' => ['nullable', 'string'],
            'cargo_type' => ['nullable', 'string'],
            'attributes' => ['nullable', 'array'],
        ]);

        $listing->update($data);

        AuditLog::record('listing.updated', "Annonce '{$listing->title}' modifiée.", $listing);

        return response()->json([
            'message' => 'Annonce modifiée avec succès.',
            'data' => $listing->fresh('category', 'images'),
        ]);
    }

    /**
     * Upload d'une ou plusieurs images pour une annonce (endpoint dédié).
     *
     * POST /v1/admin/listings/{listing}/images
     */
    public function uploadImages(Request $request, Listing $listing): JsonResponse
    {
        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'primary_index' => ['nullable', 'integer', 'min:0'],
        ]);

        $uploadedImages = [];
        $primaryIndex = $request->input('primary_index', 0);

        // Si c'est la première image, retirer le statut primary des autres
        if (! $listing->images()->where('is_primary', true)->exists()) {
            $isPrimarySet = false;
        } else {
            $isPrimarySet = true;
        }

        $sortStart = $listing->images()->max('sort_order') + 1;

        foreach ($request->file('images') as $index => $file) {
            $path = $file->store("listings/{$listing->id}", 'public');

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
            'data' => $uploadedImages,
        ], 201);
    }

    /**
     * Supprimer une image spécifique d'une annonce.
     *
     * DELETE /v1/admin/listings/{listing}/images/{image}
     */
    public function deleteImage(Listing $listing, ListingImage $image): JsonResponse
    {
        if ($image->listing_id !== $listing->id) {
            return response()->json(['message' => 'Image non trouvée pour cette annonce.'], 404);
        }

        Storage::disk('public')->delete($image->image_path);
        $image->delete();

        return response()->json(['message' => 'Image supprimée avec succès.']);
    }

    /**
     * Valider une annonce fournisseur.
     * Calcule et fixe les frais de publication selon le rôle du fournisseur.
     * Passe l'annonce en statut awaiting_payment.
     *
     * PATCH /v1/admin/listings/{listing}/approve
     */
    public function approve(Listing $listing): JsonResponse
    {
        if ($listing->status !== 'pending_validation') {
            return response()->json([
                'message' => 'Seules les annonces en attente de validation peuvent être validées.',
            ], 422);
        }

        // Calculer le tarif de publication selon le rôle du fournisseur
        $publicationFee = 0;

        if ($listing->user) {
            $providerRole = $listing->user->roles()->first();
            if ($providerRole) {
                $rate = PublicationRate::where('role_id', $providerRole->id)->first();
                $publicationFee = $rate?->amount ?? 0;
            }
        }

        $listing->update([
            'status' => 'awaiting_payment',
            'publication_fee' => $publicationFee,
            'validated_at' => now(),
            'rejection_reason' => null,
        ]);

        AuditLog::record(
            'listing.approved',
            "Annonce '{$listing->title}' validée. Frais de publication : {$publicationFee} XOF.",
            $listing,
            ['status' => 'pending_validation'],
            ['status' => 'awaiting_payment', 'publication_fee' => $publicationFee]
        );

        return response()->json([
            'message' => 'Annonce validée. En attente de paiement du fournisseur.',
            'data' => [
                'status' => $listing->status,
                'publication_fee' => $listing->publication_fee,
            ],
        ]);
    }

    /**
     * Rejeter une annonce avec motif obligatoire.
     *
     * PATCH /v1/admin/listings/{listing}/reject
     */
    public function reject(Request $request, Listing $listing): JsonResponse
    {
        if (! in_array($listing->status, ['pending_validation', 'awaiting_payment'])) {
            return response()->json([
                'message' => 'Cette annonce ne peut pas être rejetée dans son état actuel.',
            ], 422);
        }

        $request->validate([
            'rejection_reason' => ['required', 'string', 'min:10'],
        ]);

        $listing->update([
            'status' => 'rejected',
            'rejection_reason' => $request->rejection_reason,
        ]);

        AuditLog::record(
            'listing.rejected',
            "Annonce '{$listing->title}' rejetée. Motif : {$request->rejection_reason}",
            $listing
        );

        return response()->json([
            'message' => 'Annonce rejetée.',
            'data' => $listing->fresh(),
        ]);
    }

    /**
     * Archiver une annonce publiée.
     *
     * PATCH /v1/admin/listings/{listing}/archive
     */
    public function archive(Listing $listing): JsonResponse
    {
        $listing->update(['status' => 'archived']);

        AuditLog::record('listing.archived', "Annonce '{$listing->title}' archivée.", $listing);

        return response()->json(['message' => 'Annonce archivée avec succès.']);
    }

    /** DELETE /v1/admin/listings/{listing} */
    public function destroy(Listing $listing): JsonResponse
    {
        AuditLog::record('listing.deleted', "Annonce '{$listing->title}' supprimée.", $listing);
        $listing->delete();

        return response()->json(['message' => 'Annonce supprimée avec succès.']);
    }
}
