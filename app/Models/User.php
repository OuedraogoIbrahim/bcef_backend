<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['first_name', 'last_name', 'email', 'phone', 'password', 'avatar', 'has_lifetime_access', 'is_identity_verified', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'has_lifetime_access' => 'boolean',
            'is_identity_verified' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): HasOne
    {
        return $this->hasOne(Company::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function identityDocuments(): HasMany
    {
        return $this->hasMany(IdentityDocument::class);
    }

    public function latestIdentityDocument(): HasOne
    {
        return $this->hasOne(IdentityDocument::class)->latestOfMany();
    }

    public function receivedDocuments(): HasMany
    {
        return $this->hasMany(DocumentAssignment::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * Vérifie si l'utilisateur possède l'accès à l'espace administration.
     * Autorisé pour le rôle 'admin' et pour tous les rôles personnalisés non-système.
     */
    public function hasAdminAccess(): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains(function (Role $role) {
                return $role->slug === 'admin' || ! $role->isSystem();
            });
        }

        return $this->roles()
            ->where(function ($query) {
                $query->where('slug', 'admin')
                    ->orWhereNotIn('slug', Role::SYSTEM_SLUGS);
            })
            ->exists();
    }

    /**
     * Retourne la liste unique des slugs de permissions de l'utilisateur.
     *
     * @return array<string>
     */
    public function permissionSlugs(): array
    {
        if ($this->hasRole('admin')) {
            return Permission::pluck('slug')->toArray();
        }

        if ($this->relationLoaded('roles')) {
            return $this->roles
                ->flatMap(fn (Role $role) => $role->relationLoaded('permissions') ? $role->permissions : $role->permissions()->get())
                ->pluck('slug')
                ->unique()
                ->values()
                ->toArray();
        }

        return Permission::whereHas('roles.users', fn ($q) => $q->where('users.id', $this->id))
            ->pluck('slug')
            ->unique()
            ->values()
            ->toArray();
    }

    /**
     * Vérifie si l'utilisateur possède un ou plusieurs rôles donnés.
     *
     * @param string|array<string> $roles
     */
    public function hasRole(string|array $roles): bool
    {
        $roles = (array) $roles;

        if ($this->relationLoaded('roles')) {
            return $this->roles->contains(fn (Role $r) => in_array($r->slug, $roles, true));
        }

        return $this->roles()->whereIn('slug', $roles)->exists();
    }

    /**
     * Vérifie si l'utilisateur possède une permission spécifique.
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->hasRole('admin')) {
            return true;
        }

        return in_array($permission, $this->permissionSlugs(), true);
    }
}
