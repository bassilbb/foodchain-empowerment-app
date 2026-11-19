<?php

namespace App\Models;

use App\Models\Marketplace\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualInvoiceItem extends Model
{
    protected $table = 'manual_invoice_items';

    protected $fillable = [
        'manual_invoice_id', 'product_id', 'product_name', 'product_sku',
        'product_image', 'unit', 'unit_price', 'quantity', 'discount_amount',
        'line_total', 'is_active_product', 'meta',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'quantity' => 'integer',
        'discount_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
        'is_active_product' => 'boolean',
        'meta' => 'array',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ManualInvoice::class, 'manual_invoice_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
