<?php

namespace App\Models\Marketplace;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vendor extends Model
{
    use SoftDeletes;

    protected $table = 'marketplace_vendors';

    protected $fillable = [
        'user_id', 'name', 'slug', 'business_name', 'email', 'phone', 'logo',
        'description', 'address', 'city', 'state', 'status', 'rating',
        'review_count', 'commission_rate', 'wallet_balance',
        'stallion_pickup_location_id', 'stallion_enabled',
    ];

    protected $casts = [
        'rating' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'wallet_balance' => 'decimal:2',
        'stallion_enabled' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'vendor_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'vendor_id');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeSuspended($query)
    {
        return $query->where('status', 'suspended');
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function stallionPickupLocation(): BelongsTo
    {
        return $this->belongsTo(StallionPickupLocation::class, 'stallion_pickup_location_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}


