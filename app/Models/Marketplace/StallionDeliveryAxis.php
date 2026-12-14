<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StallionDeliveryAxis extends Model
{
    protected $table = 'stallion_delivery_axes';

    protected $fillable = ['name', 'slug', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    public function neighborhoods(): HasMany
    {
        return $this->hasMany(StallionAxisNeighborhood::class, 'stallion_delivery_axis_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(StallionDeliveryRate::class, 'stallion_delivery_axis_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }
}
