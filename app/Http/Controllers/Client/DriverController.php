<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DriverController — Vivier de chauffeurs, consultation par un compte connecté
 *
 * Pendant client de `Admin\DriverController`, volontairement réduit : la page
 * `/chauffeurs` du front a besoin de lister et de filtrer, rien de plus.
 *
 * Deux règles de confidentialité gouvernent ce contrôleur :
 *
 *   1. `internal_notes` ne doit jamais sortir. La garantie est structurelle —
 *      un `select()` explicite ne charge pas la colonne, donc aucun
 *      `toArray()` ultérieur ne peut la révéler, même si le modèle évolue.
 *   2. Le téléphone est une donnée personnelle : il est masqué tant que le
 *      compte n'a pas réglé l'accès à vie, selon la même mécanique que
 *      `Client\ListingController::show()` pour les coordonnées fournisseur.
 */
class DriverController extends Controller
{
    /** Colonnes exposables. `internal_notes` en est absent par construction. */
    private const PUBLIC_COLUMNS = [
        'id',
        'first_name',
        'last_name',
        'phone',
        'license_types',
        'status',
        'experience_years',
    ];

    /** Statuts filtrables, alignés sur l'enum de la table `drivers`. */
    private const STATUSES = ['available', 'on_mission', 'inactive'];

    /** Tris proposés par l'interface. */
    private const SORTS = ['name_asc', 'experience_desc'];

    /**
     * Liste paginée des chauffeurs.
     *
     * GET /v1/client/drivers
     *
     * Filtres : status, license_type, search, sort, per_page.
     *
     * Les valeurs de filtre invalides sont ignorées plutôt que rejetées : un
     * paramètre d'URL malformé ne doit pas casser la page par un 422.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Driver::query()->select(self::PUBLIC_COLUMNS);
        // Les chauffeurs retirés du vivier (soft-deleted) restent exclus :
        // ni `with_deleted` ni `only_deleted` ne sont exposés ici.

        // --- Statut ---
        if (in_array($request->input('status'), self::STATUSES, true)) {
            $query->where('status', $request->input('status'));
        }

        // --- Catégorie de permis (colonne JSON `license_types`) ---
        if ($request->filled('license_type')) {
            $licenseType = $request->input('license_type');

            // Même normalisation qu'à l'écriture côté admin : « c » vaut « C ».
            if (is_string($licenseType) && strlen($licenseType) === 1) {
                $licenseType = strtoupper($licenseType);
            }

            $query->whereJsonContains('license_types', $licenseType);
        }

        // --- Recherche ---
        // Sur le nom uniquement. Le téléphone est volontairement exclu : le
        // masquer dans la réponse tout en le laissant interrogeable
        // permettrait de le reconstituer par recherches successives.
        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($builder) use ($search) {
                $builder->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%");
            });
        }

        // --- Tri ---
        $sort = in_array($request->input('sort'), self::SORTS, true)
            ? $request->input('sort')
            : 'name_asc';

        if ($sort === 'experience_desc') {
            // MySQL place les NULL en fin de tri décroissant : les chauffeurs
            // sans ancienneté renseignée ferment donc la liste.
            $query->orderByDesc('experience_years')->orderBy('last_name');
        } else {
            $query->orderBy('last_name')->orderBy('first_name');
        }

        // --- Pagination ---
        // Borné à 48 comme le catalogue : `per_page` vient de l'URL, une valeur
        // démesurée ne doit pas pouvoir vider la table en une requête.
        $perPage = min(max((int) $request->input('per_page', 12), 1), 48);

        $hasAccess = (bool) $request->user()?->has_lifetime_access;

        $payload = $query->paginate($perPage)
            ->through(function (Driver $driver) use ($hasAccess) {
                $data = $driver->toArray();

                if (! $hasAccess) {
                    $data['phone'] = null;
                }

                $data['contact_info_locked'] = ! $hasAccess;

                return $data;
            })
            ->toArray();

        // Le drapeau est porté par chauffeur — la carte en a besoin — et le
        // message une seule fois, pour le bandeau de la page.
        if (! $hasAccess) {
            $payload['contact_unlock_message'] =
                'Activez votre accès à vie pour joindre directement les chauffeurs.';
        }
        return response()->json($payload);
    }
}
