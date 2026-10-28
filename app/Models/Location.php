<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'address', 'city', 'type', 'parent_id'];

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** Wilayah induk (mis. GUDANG MEDAN -> AREA). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Lokasi turunan (mis. AREA -> 8 gudang kota). */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
