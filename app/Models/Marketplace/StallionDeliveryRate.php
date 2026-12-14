<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StallionDeliveryRate extends Model
{
    protected $table = 'stallion_delivery_rates';

    public const METHOD_BIKE = 'bike';
    public const METHOD_SHUTTLE = 'shuttle';
    public const METHOD_VAN = 'van';

    public const METHODS = [self::METHOD_BIKE, self::METHOD_SHUTTLE, self::METHOD_VAN];

    protected $fillable = [
        'stallion_pickup_location_id',
        'stallion_delivery_axis_id',
        'delivery_method',
        'base_fee',
        'is_available',
    ];

    protected $casts = [
        'base_fee' => 'decimal:2',
        'is_available' => 'boolean',
    ];

    public function pickupLocation(): BelongsTo
    {
        return $this->belongsTo(StallionPickupLocation::class, 'stallion_pickup_location_id');
    }

    public function axis(): BelongsTo
    {
        return $this->belongsTo(StallionDeliveryAxis::class, 'stallion_delivery_axis_id');
    }
}
