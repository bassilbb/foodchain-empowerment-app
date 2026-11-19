<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualInvoicePayment extends Model
{
    protected $table = 'manual_invoice_payments';

    /**
     * Manual invoices may be settled through any of the business's offline
     * channels. Online gateways stay available for reconciliation purposes.
     */
    public const PAYMENT_METHODS = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'pos' => 'POS / Card',
        'cheque' => 'Cheque',
        'paystack' => 'Paystack',
        'flutterwave' => 'Flutterwave',
        'other' => 'Other',
    ];

    protected $fillable = [
        'manual_invoice_id', 'amount', 'payment_method', 'payment_reference',
        'payment_date', 'notes', 'recorded_by', 'status',
        'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'reversed_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ManualInvoice::class, 'manual_invoice_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'recorded_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reversed_by');
    }

    public function isReversed(): bool
    {
        return $this->status === 'reversed';
    }

    public function getMethodLabelAttribute(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? ucfirst(str_replace('_', ' ', (string) $this->payment_method));
    }
}
