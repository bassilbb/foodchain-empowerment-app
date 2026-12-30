<?php

namespace App\Models\Marketplace;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $table = 'marketplace_orders';

    protected $fillable = [
        'user_id', 'order_number', 'status', 'subtotal', 'discount_amount',
        'shipping_fee', 'total', 'coupon_id', 'coupon_code', 'coupon_discount',
        'service_charge_rate', 'service_charge', 'service_charge_amount',
        'payment_method', 'payment_status', 'wallet_amount', 'cash_amount',
        'delivery_type', 'delivery_address', 'delivery_city', 'delivery_state',
        'delivery_lga', 'delivery_zone_id', 'estimated_delivery_date',
        'pickup_location', 'delivery_notes', 'payment_reference', 'payment_id',
        'bulk_order_id', 'refund_amount', 'loyalty_points_earned', 'note',
        'meta', 'cancelled_at', 'refunded_at', 'delivered_at',
        'payment_gateway', 'paid_at',
        'black_butcher_delivery_location', 'black_butcher_total_weight', 'black_butcher_delivery_fee',
        'stallion_provider', 'stallion_pickup_location_id', 'stallion_pickup_location_name',
        'stallion_delivery_axis_id', 'stallion_delivery_axis_name', 'stallion_delivery_method',
        'stallion_base_fee', 'stallion_surcharge_percent', 'stallion_surcharge_amount', 'stallion_total_fee',
        'stallion_meta',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_fee' => 'decimal:2',
        'total' => 'decimal:2',
        'coupon_discount' => 'decimal:2',
        'service_charge_rate' => 'decimal:4',
        'service_charge' => 'decimal:2',
        'service_charge_amount' => 'decimal:2',
        'wallet_amount' => 'decimal:2',
        'cash_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'estimated_delivery_date' => 'date',
        'cancelled_at' => 'datetime',
        'refunded_at' => 'datetime',
        'delivered_at' => 'datetime',
        'paid_at' => 'datetime',
        'meta' => 'array',
        'black_butcher_total_weight' => 'decimal:2',
        'black_butcher_delivery_fee' => 'decimal:2',
        'stallion_base_fee' => 'decimal:2',
        'stallion_surcharge_percent' => 'decimal:2',
        'stallion_surcharge_amount' => 'decimal:2',
        'stallion_total_fee' => 'decimal:2',
        'stallion_meta' => 'array',
    ];

    public const STATUSES = [
        'pending' => 'Pending',
        'paid' => 'Paid',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'packed' => 'Packed',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'refunded' => 'Refunded',
    ];

    public const PAYMENT_METHODS = [
        'wallet' => 'FoodChain Wallet',
        'cash' => 'Cash on Delivery',
        'paystack' => 'Paystack',
        'flutterwave' => 'Flutterwave',
        'mono' => 'Mono (Bank Account)',
        'bank_transfer' => 'Bank Transfer',
        'payment_on_delivery' => 'Payment on Delivery',
        'wallet_cash' => 'Wallet + Cash',
        'wallet_paystack' => 'Wallet + Card',
    ];

    /**
     * Statuses that no longer count towards sales. Shared by the dashboard and
     * the reports so both agree on what revenue means.
     */
    public const VOID_STATUSES = ['cancelled', 'refunded'];

    /**
     * Terminal order statuses and the item status they imply.
     *
     * Vendor earnings are derived from order items whose status is `delivered`
     * (see VendorEarningsService::PAYABLE_ITEM_STATUSES), so an order that
     * reaches `delivered` without cascading would never become payable.
     * A refunded sale collapses to `cancelled` because `refunded` is not a
     * status the vendor fulfilment queue understands.
     */
    public const ITEM_STATUS_CASCADE = [
        'delivered' => 'delivered',
        'cancelled' => 'cancelled',
        'refunded' => 'cancelled',
    ];

    public function scopeEarning($query)
    {
        return $query->whereNotIn('status', self::VOID_STATUSES);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class, 'order_id')->orderBy('created_at');
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function isPaid(): bool
    {
        return in_array($this->payment_status, ['paid', 'partially_paid']);
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, ['pending', 'paid', 'confirmed']);
    }

    public function isReturnable(): bool
    {
        return in_array($this->status, ['delivered']);
    }

    public function updateStatus(string $status, ?string $note = null, $changedBy = null): void
    {
        $this->update(['status' => $status]);

        if ($status === 'delivered') {
            $this->update(['delivered_at' => now()]);
        }

        if ($status === 'cancelled') {
            $this->update(['cancelled_at' => now()]);
        }

        if ($status === 'refunded') {
            $this->update(['refunded_at' => now()]);
        }

        $this->cascadeItemStatus($status);

        OrderStatusHistory::create([
            'order_id' => $this->id,
            'status' => $status,
            'note' => $note,
            'changed_by_type' => $changedBy ? get_class($changedBy) : null,
            'changed_by_id' => $changedBy?->id,
        ]);
    }

    /**
     * Mirror a terminal order status onto every item on the order.
     *
     * Items are the unit of vendor fulfilment and of vendor earnings, so they
     * must not be left behind when the parent order moves on. Non-terminal
     * statuses are ignored: those are progressed item by item.
     */
    protected function cascadeItemStatus(string $status): void
    {
        $itemStatus = self::ITEM_STATUS_CASCADE[$status] ?? null;

        if ($itemStatus === null) {
            return;
        }

        $this->items()
            ->where('status', '!=', $itemStatus)
            ->update(['status' => $itemStatus]);
    }

    public static function generateOrderNumber(): string
    {
        do {
            $number = 'FC-'.date('ymd').'-'.strtoupper(substr(md5(uniqid()), 0, 6));
        } while (self::where('order_number', $number)->exists());

        return $number;
    }
}
