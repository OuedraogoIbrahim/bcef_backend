<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminDocument extends Model
{
    protected $fillable = [
        'created_by',
        'title',
        'description',
        'file_path',
        'requires_response',
    ];

    protected function casts(): array
    {
        return [
            'requires_response' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Clé étrangère explicite : la colonne se nomme `document_id` et non
     * `admin_document_id` que Laravel déduirait du nom du modèle.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(DocumentAssignment::class, 'document_id');
    }
}
