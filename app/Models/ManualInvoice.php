<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ManualInvoice extends Model
{
    use SoftDeletes;

    protected $table = 'manual_invoices';

    public const SOURCE = 'manual_invoice';

    public const SERVICE_CHARGE_TYPES = ['fixed', 'percentage'];

    public const DISCOUNT_TYPES = ['fixed', 'percentage'];

    public const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid', 'cancelled'];

    public const STATUS_ISSUED = 'issued';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'invoice_number', 'public_token', 'source',
        'customer_id', 'customer_name', 'customer_phone', 'customer_email',
        'delivery_address', 'delivery_state', 'delivery_city', 'delivery_lga', 'customer_notes',
        'invoice_date', 'due_date',
        'subtotal', 'service_charge_type', 'service_charge_value', 'service_charge_amount',
        'delivery_fee', 'discount_type', 'discount_value', 'discount_amount',
        'grand_total', 'amount_paid', 'outstanding_balance',
        'payment_status', 'status', 'notes', 'terms',
        'created_by', 'updated_by', 'cancelled_by', 'cancelled_at', 'cancellation_reason',
        'sent_at', 'last_sent_to', 'last_sent_channel', 'meta',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'service_charge_value' => 'decimal:2',
        'service_charge_amount' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'discount_value' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'outstanding_balance' => 'decimal:2',
        'cancelled_at' => 'datetime',
        'sent_at' => 'datetime',
        'meta' => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ManualInvoiceItem::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ManualInvoicePayment::class)->latest('payment_date')->latest('id');
    }

    public function completedPayments(): HasMany
    {
        return $this->hasMany(ManualInvoicePayment::class)->where('status', 'completed');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ManualInvoiceActivityLog::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'cancelled_by');
    }

    // Scopes

    public function scopeIssued($query)
    {
        return $query->where('status', self::STATUS_ISSUED);
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', self::STATUS_CANCELLED);
    }

    public function scopePaid($query)
    {
        return $query->where('payment_status', 'paid');
    }

    public function scopeUnpaid($query)
    {
        return $query->where('payment_status', 'unpaid');
    }

    public function scopePartiallyPaid($query)
    {
        return $query->where('payment_status', 'partial');
    }

    /**
     * Overdue is derived, never stored: an invoice is overdue when it is still
     * owing and its due date has passed.
     */
    public function scopeOverdue($query)
    {
        return $query->whereIn('payment_status', ['unpaid', 'partial'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString());
    }

    public function scopeFilter($query, array $filters)
    {
        return $query
            ->when($filters['search'] ?? null, function ($q, $search) {
                $like = '%'.trim($search).'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('invoice_number', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('customer_phone', 'like', $like)
                        ->orWhere('customer_email', 'like', $like);
                });
            })
            ->when($filters['status'] ?? null, function ($q, $status) {
                if ($status === 'overdue') {
                    $q->overdue();
                } else {
                    $q->where('payment_status', $status);
                }
            })
            ->when($filters['invoice_status'] ?? null, function ($q, $status) {
                $q->where('status', $status);
            })
            ->when($filters['customer_id'] ?? null, function ($q, $customerId) {
                $q->where('customer_id', $customerId);
            })
            ->when($filters['created_by'] ?? null, function ($q, $adminId) {
                $q->where('created_by', $adminId);
            })
            ->when($filters['date_from'] ?? null, function ($q, $from) {
                $q->whereDate('invoice_date', '>=', $from);
            })
            ->when($filters['date_to'] ?? null, function ($q, $to) {
                $q->whereDate('invoice_date', '<=', $to);
            });
    }

    // Derived values

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isOverdue(): bool
    {
        return in_array($this->payment_status, ['unpaid', 'partial'], true)
            && $this->due_date !== null
            && $this->due_date->isBefore(now()->startOfDay());
    }

    /** Status shown in the UI, including the derived "overdue" state. */
    public function getEffectiveStatusAttribute(): string
    {
        if ($this->isCancelled()) {
            return 'cancelled';
        }

        if ($this->isPaid()) {
            return 'paid';
        }

        return $this->isOverdue() ? 'overdue' : $this->payment_status;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->effective_status) {
            'paid' => 'Paid',
            'partial' => 'Partially Paid',
            'overdue' => 'Overdue',
            'cancelled' => 'Cancelled',
            default => 'Unpaid',
        };
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->effective_status) {
            'paid' => 'badge-success',
            'partial' => 'badge-info',
            'overdue' => 'badge-warning',
            'cancelled' => 'badge-error',
            default => 'badge-dark',
        };
    }

    public function getServiceChargeLabelAttribute(): string
    {
        if ((float) $this->service_charge_amount <= 0) {
            return 'Service Charge';
        }

        if ($this->service_charge_type === 'percentage') {
            return 'Service Charge ('.rtrim(rtrim(number_format((float) $this->service_charge_value, 2), '0'), '.').'%)';
        }

        return 'Service Charge';
    }

    public function getDiscountLabelAttribute(): string
    {
        if ($this->discount_type === 'percentage' && (float) $this->discount_value > 0) {
            return 'Discount ('.rtrim(rtrim(number_format((float) $this->discount_value, 2), '0'), '.').'%)';
        }

        return 'Discount';
    }

    public function getIsEditableAttribute(): bool
    {
        return ! $this->isCancelled() && ! $this->isPaid();
    }

    public function getFinancialsLockedAttribute(): bool
    {
        return (float) $this->amount_paid > 0;
    }

    public function getCustomerDisplayNameAttribute(): string
    {
        return $this->customer_name ?: ($this->customer?->full_name ?? 'Customer');
    }

    public function getTotalItemsAttribute(): int
    {
        return (int) $this->items->sum('quantity');
    }

    public function refreshPaymentTotals(): void
    {
        $paid = (float) $this->completedPayments()->sum('amount');
        $grand = (float) $this->grand_total;
        $outstanding = max(0, round($grand - $paid, 2));

        $status = 'unpaid';
        if ($this->isCancelled()) {
            $status = 'cancelled';
        } elseif ($paid >= $grand - 0.009 && $grand > 0) {
            $status = 'paid';
        } elseif ($paid > 0) {
            $status = 'partial';
        }

        $this->forceFill([
            'amount_paid' => round($paid, 2),
            'outstanding_balance' => $outstanding,
            'payment_status' => $status,
        ])->save();
    }
}
