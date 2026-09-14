<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'description',
        'type',
    ];

    /**
     * Get typed value.
     */
    public function getTypedValueAttribute()
    {
        if ($this->key === 'logo' && !empty($this->value)) {
            if (str_starts_with($this->value, 'http://') || str_starts_with($this->value, 'https://')) {
                return $this->value;
            }
            return \Illuminate\Support\Facades\Storage::disk('public')->url($this->value);
        }

        return match ($this->type) {
            'boolean' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $this->value,
            'float', 'decimal' => (float) $this->value,
            'json' => json_decode($this->value, true),
            default => $this->value,
        };
    }

    /**
     * Helper to get a setting value by key.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        return $setting ? $setting->typed_value : $default;
    }
}
