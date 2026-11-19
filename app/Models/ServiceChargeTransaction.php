<?php

namespace App\Models;

use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderItem;
use App\Models\Marketplace\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceChargeTransaction extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_EARNED = 'earned';
    public const STATUS_REFUNDED = 'refunded';
    public const STATUS_CANCELLED = 'cancelled';

    /** Statuses that represent charges that were actually collected at least once. */
    public const GROSS_STATUSES = [self::STATUS_EARNED, self::STATUS_REFUNDED];

    protected $table = 'service_charge_transactions';

    protected $fillable = [
        'order_id', 'order_item_id', 'product_id', 'product_name', 'product_sku',
        'category_id', 'user_id', 'original_unit_price', 'service_charge_rate',
        'rate_percent', 'charge_per_unit', 'quantity', 'total_service_charge',
        'adjusted_unit_price', 'line_total', 'order_number', 'transaction_date',
        'order_status', 'payment_status', 'status', 'refunded_amount',
        'reversal_reason', 'confirmed_at',
    ];

    protected $casts = [
        'original_unit_price' => 'decimal:2',
        'service_charge_rate' => 'decimal:4',
        'rate_percent' => 'decimal:2',
        'charge_per_unit' => 'decimal:2',
        'total_service_charge' => 'decimal:2',
        'adjusted_unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'transaction_date' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Charges that were at some point collected (gross, before refunds). */
    public function scopeGross(Builder $query): Builder
    {
        return $query->whereIn('status', self::GROSS_STATUSES);
    }

    /** Charges currently retained by the business (gross minus refunds). */
    public function scopeNet(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_EARNED);
    }

    public function getNetServiceChargeAttribute(): float
    {
        if (! in_array($this->status, self::GROSS_STATUSES, true)) {
            return 0.0;
        }

        return round(max(0, (float) $this->total_service_charge - (float) $this->refunded_amount), 2);
    }
}
