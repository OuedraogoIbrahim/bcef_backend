<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    /** Slugs créés par le seeder système — immuables, non supprimables. */
    public const SYSTEM_SLUGS = [
        'admin',
        'vehicle_seller',
        'appliance_seller',
        'transporter',
        'client',
    ];

    protected $fillable = ['name', 'slug', 'description'];

    /** Indique si un slug correspond à un rôle système. */
    public static function isSystemSlug(string $slug): bool
    {
        return in_array($slug, self::SYSTEM_SLUGS, true);
    }

    /** Indique si ce rôle fait partie du système et ne peut pas être touché. */
    public function isSystem(): bool
    {
        return in_array($this->slug, self::SYSTEM_SLUGS, true);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function publicationRates(): HasMany
    {
        return $this->hasMany(PublicationRate::class);
    }
}
