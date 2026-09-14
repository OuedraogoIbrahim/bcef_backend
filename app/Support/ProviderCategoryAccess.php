<?php

namespace App\Support;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Périmètre de catégories ouvert à chaque rôle fournisseur.
 *
 * Un vendeur de véhicules ne publie que dans « Véhicules », un vendeur
 * d'électroménager que dans « Électroménager », un transporteur que dans
 * « Transport de marchandises ».
 *
 * La catégorie « Location de véhicules » n'a volontairement pas de rôle
 * fournisseur : les offres de location sont publiées par l'administration
 * (permission `publish_rental`), pour le compte de BCEF ou d'un partenaire
 * loueur.
 *
 * La correspondance se fait par **slug** et non par identifiant : les quatre
 * catégories visées sont marquées `is_system` et leur suppression est refusée,
 * leur slug est donc stable — alors qu'un id dépend de l'ordre de seeding.
 *
 * Un compte cumulant plusieurs rôles obtient l'union de leurs périmètres.
 */
final class ProviderCategoryAccess
{
    /**
     * Slugs de catégorie autorisés, par slug de rôle.
     *
     * Toute catégorie hors de cette table reste fermée aux fournisseurs : une
     * catégorie créée par l'administration n'est donc publiable que par elle,
     * tant qu'elle n'est pas rattachée ici à un rôle.
     */
    private const MAP = [
        'vehicle_seller'   => ['vehicules'],
        'appliance_seller' => ['electromenager'],
        'transporter'      => ['transport-marchandises'],
    ];

    /**
     * Slugs de catégorie ouverts à cet utilisateur, tous rôles confondus.
     *
     * @return array<int, string>
     */
    public static function slugsFor(User $user): array
    {
        $slugs = [];

        foreach ($user->roles()->pluck('slug') as $roleSlug) {
            foreach (self::MAP[$roleSlug] ?? [] as $categorySlug) {
                $slugs[] = $categorySlug;
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * Catégories ouvertes à cet utilisateur.
     *
     * @param  bool  $activeOnly  Exclure les catégories désactivées par l'admin.
     * @return Collection<int, Category>
     */
    public static function categoriesFor(User $user, bool $activeOnly = true): Collection
    {
        $slugs = self::slugsFor($user);

        if ($slugs === []) {
            return collect();
        }

        return Category::query()
            ->whereIn('slug', $slugs)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();
    }

    /**
     * Identifiants de catégorie ouverts à cet utilisateur.
     *
     * @return array<int, int>
     */
    public static function allowedIdsFor(User $user, bool $activeOnly = true): array
    {
        return self::categoriesFor($user, $activeOnly)->pluck('id')->all();
    }

    /**
     * Message de refus nommant les catégories réellement ouvertes.
     *
     * Un « catégorie invalide » laisserait le fournisseur deviner ; on lui dit
     * ce à quoi son activité lui donne droit.
     */
    public static function refusalMessage(User $user): string
    {
        $names = self::categoriesFor($user)->pluck('name');

        if ($names->isEmpty()) {
            return 'Aucune catégorie n\'est ouverte à votre activité. Contactez l\'administrateur BCEF.';
        }

        return 'Votre activité ne vous permet de publier que dans : ' . $names->implode(', ') . '.';
    }
}
