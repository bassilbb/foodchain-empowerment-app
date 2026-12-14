<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StallionAxisNeighborhood extends Model
{
    protected $table = 'stallion_axis_neighborhoods';

    protected $fillable = ['stallion_delivery_axis_id', 'name', 'normalized_name'];

    public function axis(): BelongsTo
    {
        return $this->belongsTo(StallionDeliveryAxis::class, 'stallion_delivery_axis_id');
    }

    public static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9\s\/\-]/', ' ', $value);
        $value = preg_replace('/\s+/', ' ', $value);
        return trim((string) $value);
    }
}
