<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StallionPickupLocation extends Model
{
    protected $table = 'stallion_pickup_locations';

    protected $fillable = ['name', 'slug', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    public function rates(): HasMany
    {
        return $this->hasMany(StallionDeliveryRate::class, 'stallion_pickup_location_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }
}
