<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Listing extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'category_id',
        'rental_partner_id',
        'owner_type',
        'title',
        'slug',
        'description',
        'price',
        'price_period',
        'status',
        'rejection_reason',
        'publication_fee',
        'validated_at',
        'published_at',
        'origin',
        'destination',
        'cargo_type',
        'attributes',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'publication_fee' => 'decimal:2',
            'validated_at' => 'datetime',
            'published_at' => 'datetime',
            'attributes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function rentalPartner(): BelongsTo
    {
        return $this->belongsTo(RentalPartner::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class)->orderBy('sort_order');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Scope for publicly visible published listings.
     */
    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }
}
