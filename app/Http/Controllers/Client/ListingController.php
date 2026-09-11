<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ListingController (Client) — Catalogue public des annonces
 *
 * Toutes les routes de ce controller sont publiques (sans authentification).
 * Le client peut parcourir et voir les détails des annonces publiées.
 *
 * Note : Les coordonnées du fournisseur (téléphone, email) ne sont visibles
 * que si le client a has_lifetime_access = true.
 */
class ListingController extends Controller
{
    /**
     * Parcourir les annonces publiées avec filtres avancés.
     *
     * GET /v1/client/listings
     * Paramètres :
     *   - category_id (int)
     *   - category_slug (string)
     *   - type (string) : product | service | rental
     *   - price_min / price_max (numeric)
     *   - search (string) : titre ou description
     *   - price_period (string) : fixed | per_day | per_trip | estimate
     *   - per_page (int, défaut 20)
     */
    public function index(Request $request): JsonResponse
    {
        $query = Listing::published()
            ->with([
                'category:id,name,slug,type',
                'images' => fn ($q) => $q->where('is_primary', true)->limit(1),
            ])
            ->select([
                'id', 'category_id', 'title', 'slug', 'description',
                'price', 'price_period', 'origin', 'destination',
                'cargo_type', 'published_at', 'user_id',
            ]);

        // Filtre par catégorie (id ou slug)
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('category_slug')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->category_slug));
        }

        // Filtre par type de catégorie (product, service, rental)
        if ($request->filled('type')) {
            $query->whereHas('category', fn ($q) => $q->where('type', $request->type));
        }

        // Filtre par fourchette de prix
        if ($request->filled('price_min')) {
            $query->where('price', '>=', $request->price_min);
        }

        if ($request->filled('price_max')) {
            $query->where('price', '<=', $request->price_max);
        }

        // Filtre par période de prix
        if ($request->filled('price_period')) {
            $query->where('price_period', $request->price_period);
        }

        // Recherche textuelle : titre ou description
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filtre spécifique Transport : origine/destination
        if ($request->filled('origin')) {
            $query->where('origin', 'like', "%{$request->origin}%");
        }

        if ($request->filled('destination')) {
            $query->where('destination', 'like', "%{$request->destination}%");
        }

        $listings = $query->latest('published_at')->paginate($request->per_page ?? 20);

        return response()->json($listings);
    }

    /**
     * Détail d'une annonce publiée.
     *
     * GET /v1/client/listings/{listing}
     *
     * Les informations de contact du fournisseur (téléphone, email entreprise)
     * sont masquées si le client n'a pas d'accès à vie.
     * Détecte automatiquement si le demandeur est authentifié ou non.
     */
    public function show(Request $request, Listing $listing): JsonResponse
    {
        if ($listing->status !== 'published') {
            return response()->json(['message' => 'Cette annonce n\'est pas disponible.'], 404);
        }

        $listing->load([
            'category:id,name,slug,type',
            'images',
            'user:id,first_name,last_name',
            'user.company:id,user_id,company_name,logo,city,contact_1,contact_2,whatsapp_contact,email,description',
        ]);

        $data = $listing->toArray();

        // Déterminer si l'utilisateur a accès aux coordonnées de contact
        $hasAccess = false;
        if ($request->bearerToken()) {
            $authUser = auth('sanctum')->user();
            $hasAccess = $authUser && $authUser->has_lifetime_access;
        }

        if (! $hasAccess && isset($data['user']['company'])) {
            // Masquer les informations de contact sensibles
            $data['user']['company']['contact_1']        = null;
            $data['user']['company']['contact_2']        = null;
            $data['user']['company']['whatsapp_contact'] = null;
            $data['user']['company']['email']            = null;
            $data['contact_info_locked']                 = true;
            $data['contact_unlock_message']              = 'Activez votre compte pour accéder aux coordonnées du fournisseur.';
        } else {
            $data['contact_info_locked'] = false;
        }

        return response()->json(['data' => $data]);
    }
}
