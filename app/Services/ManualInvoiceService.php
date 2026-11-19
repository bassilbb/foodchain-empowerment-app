<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\ManualInvoice;
use App\Models\ManualInvoiceActivityLog;
use App\Models\ManualInvoiceItem;
use App\Models\ManualInvoicePayment;
use App\Models\Marketplace\Product;
use App\Models\MembershipTier;
use App\Models\User;
use App\Services\ServiceCharge\ServiceChargeConfig;
use App\Services\ServiceCharge\ServiceChargeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * All manual-invoice money handling lives here so the HTTP layer can never
 * persist client-supplied totals. Every amount is recalculated from the
 * catalogue and the submitted quantities before a row is written.
 */
class ManualInvoiceService
{
    public const DEFAULT_TERMS = 'Payment is due on or before the due date shown above. Please quote the invoice number as the payment reference. Goods remain the property of FoodChain until paid for in full. Delivery timelines are confirmed by the sales officer.';

    public function __construct(
        private ServiceChargeService $serviceCharge,
        private ServiceChargeConfig $serviceChargeConfig,
    ) {}

    public function canOverridePrice(AdminUser $actor): bool
    {
        return $actor->hasPermission('manual_invoice_edit');
    }

    public function nextInvoiceNumber(): string
    {
        $year = (int) now()->year;

        $sequence = DB::transaction(function () use ($year) {
            $row = DB::table('manual_invoice_sequences')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                DB::table('manual_invoice_sequences')->insert([
                    'year' => $year,
                    'last_number' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = DB::table('manual_invoice_sequences')
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();
            }

            $next = ((int) $row->last_number) + 1;

            DB::table('manual_invoice_sequences')
                ->where('id', $row->id)
                ->update(['last_number' => $next, 'updated_at' => now()]);

            return $next;
        });

        return sprintf('FCM-INV-%d-%06d', $year, $sequence);
    }

    public function create(array $data, AdminUser $actor): ManualInvoice
    {
        $prepared = $this->prepare($data, $actor);

        return DB::transaction(function () use ($prepared, $actor) {
            $customer = $this->resolveCustomer($prepared['customer'], $actor);

            $invoice = ManualInvoice::create([
                'invoice_number' => $this->nextInvoiceNumber(),
                'public_token' => $this->uniquePublicToken(),
                'source' => ManualInvoice::SOURCE,
                'customer_id' => $customer?->id,
                'customer_name' => $prepared['customer']['customer_name'],
                'customer_phone' => $prepared['customer']['customer_phone'],
                'customer_email' => $prepared['customer']['customer_email'] ?: null,
                'delivery_address' => $prepared['customer']['delivery_address'] ?: null,
                'delivery_state' => $prepared['customer']['delivery_state'] ?: null,
                'delivery_city' => $prepared['customer']['delivery_city'] ?: null,
                'delivery_lga' => $prepared['customer']['delivery_lga'] ?: null,
                'customer_notes' => $prepared['customer']['customer_notes'] ?: null,
                'invoice_date' => $prepared['invoice_date'],
                'due_date' => $prepared['due_date'],
                'subtotal' => $prepared['subtotal'],
                // Legacy columns remain zero; the charge is inside line prices.
                'service_charge_type' => $prepared['service_charge_type'],
                'service_charge_value' => $prepared['service_charge_value'],
                'service_charge_amount' => $prepared['service_charge_amount'],
                'delivery_fee' => $prepared['delivery_fee'],
                'discount_type' => $prepared['discount_type'],
                'discount_value' => $prepared['discount_value'],
                'discount_amount' => $prepared['discount_amount'],
                'grand_total' => $prepared['grand_total'],
                'amount_paid' => 0,
                'outstanding_balance' => $prepared['grand_total'],
                'payment_status' => 'unpaid',
                'status' => ManualInvoice::STATUS_ISSUED,
                'notes' => $prepared['notes'] ?: null,
                'terms' => $prepared['terms'] ?: self::DEFAULT_TERMS,
                'meta' => $prepared['service_charge_meta'],
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->replaceItems($invoice, $prepared['items']);

            $this->log($invoice, 'created', 'Invoice '.$invoice->invoice_number.' created for '.$invoice->customer_name.'.', [
                'grand_total' => $prepared['grand_total'],
                'items' => count($prepared['items']),
            ]);

            return $invoice->fresh(['items', 'customer']);
        });
    }

    public function update(ManualInvoice $invoice, array $data, AdminUser $actor): ManualInvoice
    {
        if ($invoice->isCancelled()) {
            throw ValidationException::withMessages(['invoice' => 'Cancelled invoices cannot be edited.']);
        }

        if ($invoice->isPaid()) {
            throw ValidationException::withMessages(['invoice' => 'Fully paid invoices cannot be edited.']);
        }

        $prepared = $this->prepare($data, $actor, $invoice);

        if ($invoice->financials_locked) {
            $this->assertFinancialsUnchanged($invoice, $prepared);

            $invoice->update([
                'customer_name' => $prepared['customer']['customer_name'],
                'customer_phone' => $prepared['customer']['customer_phone'],
                'customer_email' => $prepared['customer']['customer_email'] ?: null,
                'delivery_address' => $prepared['customer']['delivery_address'] ?: null,
                'delivery_state' => $prepared['customer']['delivery_state'] ?: null,
                'delivery_city' => $prepared['customer']['delivery_city'] ?: null,
                'delivery_lga' => $prepared['customer']['delivery_lga'] ?: null,
                'customer_notes' => $prepared['customer']['customer_notes'] ?: null,
                'due_date' => $prepared['due_date'],
                'notes' => $prepared['notes'] ?: null,
                'terms' => $prepared['terms'] ?: self::DEFAULT_TERMS,
                'updated_by' => $actor->id,
            ]);

            $this->log($invoice, 'updated_contact_details', 'Contact and delivery details updated after a payment was recorded.');

            return $invoice->fresh(['items', 'customer']);
        }

        if ((float) $prepared['grand_total'] + 0.009 < (float) $invoice->amount_paid) {
            throw ValidationException::withMessages([
                'items' => 'The invoice total cannot be lower than the amount already paid.',
            ]);
        }

        $old = [
            'subtotal' => (string) $invoice->subtotal,
            'delivery_fee' => (string) $invoice->delivery_fee,
            'discount_amount' => (string) $invoice->discount_amount,
            'grand_total' => (string) $invoice->grand_total,
            'due_date' => optional($invoice->due_date)->toDateString(),
        ];

        DB::transaction(function () use ($invoice, $prepared, $actor, $old) {
            $invoice->update([
                'customer_name' => $prepared['customer']['customer_name'],
                'customer_phone' => $prepared['customer']['customer_phone'],
                'customer_email' => $prepared['customer']['customer_email'] ?: null,
                'delivery_address' => $prepared['customer']['delivery_address'] ?: null,
                'delivery_state' => $prepared['customer']['delivery_state'] ?: null,
                'delivery_city' => $prepared['customer']['delivery_city'] ?: null,
                'delivery_lga' => $prepared['customer']['delivery_lga'] ?: null,
                'customer_notes' => $prepared['customer']['customer_notes'] ?: null,
                'invoice_date' => $prepared['invoice_date'],
                'due_date' => $prepared['due_date'],
                'subtotal' => $prepared['subtotal'],
                // Legacy columns remain zero; the charge is inside line prices.
                'service_charge_type' => $prepared['service_charge_type'],
                'service_charge_value' => $prepared['service_charge_value'],
                'service_charge_amount' => $prepared['service_charge_amount'],
                'delivery_fee' => $prepared['delivery_fee'],
                'discount_type' => $prepared['discount_type'],
                'discount_value' => $prepared['discount_value'],
                'discount_amount' => $prepared['discount_amount'],
                'grand_total' => $prepared['grand_total'],
                'outstanding_balance' => max(0, round($prepared['grand_total'] - (float) $invoice->amount_paid, 2)),
                'notes' => $prepared['notes'] ?: null,
                'terms' => $prepared['terms'] ?: self::DEFAULT_TERMS,
                'meta' => $this->mergedChargeMeta($invoice, $prepared['service_charge_meta']),
                'updated_by' => $actor->id,
            ]);

            $this->replaceItems($invoice, $prepared['items']);
            $invoice->refreshPaymentTotals();

            $new = [
                'subtotal' => (string) $invoice->subtotal,
                'delivery_fee' => (string) $invoice->delivery_fee,
                'discount_amount' => (string) $invoice->discount_amount,
                'grand_total' => (string) $invoice->grand_total,
                'due_date' => optional($invoice->due_date)->toDateString(),
            ];

            $this->log($invoice, 'updated', 'Invoice details updated.', AuditService::changed($old, $new));
        });

        return $invoice->fresh(['items', 'customer']);
    }

    public function duplicate(ManualInvoice $invoice, AdminUser $actor): ManualInvoice
    {
        $invoice->loadMissing('items');

        return DB::transaction(function () use ($invoice, $actor) {
            $copy = ManualInvoice::create([
                'invoice_number' => $this->nextInvoiceNumber(),
                'public_token' => $this->uniquePublicToken(),
                'source' => ManualInvoice::SOURCE,
                'customer_id' => $invoice->customer_id,
                'customer_name' => $invoice->customer_name,
                'customer_phone' => $invoice->customer_phone,
                'customer_email' => $invoice->customer_email,
                'delivery_address' => $invoice->delivery_address,
                'delivery_state' => $invoice->delivery_state,
                'delivery_city' => $invoice->delivery_city,
                'delivery_lga' => $invoice->delivery_lga,
                'customer_notes' => $invoice->customer_notes,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(7)->toDateString(),
                'subtotal' => $invoice->subtotal,
                // The charge is embedded in line prices; never carry a
                // separate charge onto the duplicated document.
                'service_charge_type' => 'fixed',
                'service_charge_value' => 0,
                'service_charge_amount' => 0,
                'delivery_fee' => $invoice->delivery_fee,
                'discount_type' => $invoice->discount_type,
                'discount_value' => $invoice->discount_value,
                'discount_amount' => $invoice->discount_amount,
                'grand_total' => $invoice->grand_total,
                'amount_paid' => 0,
                'outstanding_balance' => $invoice->grand_total,
                'payment_status' => 'unpaid',
                'status' => ManualInvoice::STATUS_ISSUED,
                'notes' => $invoice->notes,
                'terms' => $invoice->terms,
                'meta' => $invoice->meta,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            foreach ($invoice->items as $item) {
                ManualInvoiceItem::create([
                    'manual_invoice_id' => $copy->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'product_sku' => $item->product_sku,
                    'product_image' => $item->product_image,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price,
                    'quantity' => $item->quantity,
                    'discount_amount' => $item->discount_amount,
                    'line_total' => $item->line_total,
                    'is_active_product' => $item->is_active_product,
                    'meta' => $item->meta,
                ]);
            }

            $this->log($copy, 'duplicated', 'Duplicated from '.$invoice->invoice_number.'.');

            return $copy->fresh(['items']);
        });
    }

    public function recordPayment(ManualInvoice $invoice, array $data, AdminUser $actor): ManualInvoicePayment
    {
        return DB::transaction(function () use ($invoice, $data, $actor) {
            /** @var ManualInvoice $locked */
            $locked = ManualInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['amount' => 'Payments cannot be recorded against a cancelled invoice.']);
            }

            $amount = round((float) ($data['amount'] ?? 0), 2);
            $outstanding = round((float) $locked->outstanding_balance, 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'The payment amount must be greater than zero.']);
            }

            if ($amount > $outstanding + 0.009) {
                throw ValidationException::withMessages([
                    'amount' => 'The payment cannot exceed the outstanding balance of '.format_currency($outstanding).'.',
                ]);
            }

            $payment = ManualInvoicePayment::create([
                'manual_invoice_id' => $locked->id,
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'payment_reference' => $data['payment_reference'] ?? null,
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
                'status' => 'completed',
            ]);

            $locked->refreshPaymentTotals();
            $this->log($locked, 'payment_recorded', 'Payment of '.format_currency($amount).' recorded via '.$payment->method_label.'.', [
                'payment_id' => $payment->id,
                'amount' => $amount,
                'outstanding_balance' => (string) $locked->outstanding_balance,
            ]);

            return $payment->fresh(['recorder']);
        });
    }

    public function reversePayment(ManualInvoicePayment $payment, AdminUser $actor, ?string $reason = null): void
    {
        if ($payment->isReversed()) {
            throw ValidationException::withMessages(['payment' => 'This payment has already been reversed.']);
        }

        DB::transaction(function () use ($payment, $actor, $reason) {
            $payment->update([
                'status' => 'reversed',
                'reversed_at' => now(),
                'reversed_by' => $actor->id,
                'reversal_reason' => $reason,
            ]);

            $invoice = $payment->invoice()->lockForUpdate()->firstOrFail();
            $invoice->refreshPaymentTotals();

            $this->log($invoice, 'payment_reversed', 'Payment of '.format_currency($payment->amount).' reversed.', [
                'payment_id' => $payment->id,
                'reason' => $reason,
            ]);
        });
    }

    public function cancel(ManualInvoice $invoice, AdminUser $actor, string $reason): void
    {
        if ($invoice->isCancelled()) {
            return;
        }

        if ((float) $invoice->amount_paid > 0) {
            throw ValidationException::withMessages([
                'invoice' => 'Reverse all recorded payments before cancelling this invoice.',
            ]);
        }

        $invoice->update([
            'status' => ManualInvoice::STATUS_CANCELLED,
            'payment_status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by' => $actor->id,
            'cancellation_reason' => $reason,
            'updated_by' => $actor->id,
        ]);

        $this->log($invoice, 'cancelled', 'Invoice cancelled: '.$reason, ['reason' => $reason]);
    }

    public function delete(ManualInvoice $invoice, AdminUser $actor): void
    {
        if ($invoice->isCancelled()) {
            throw ValidationException::withMessages(['invoice' => 'Cancelled invoices must be retained for audit purposes.']);
        }

        if ((float) $invoice->amount_paid > 0 || $invoice->payments()->exists()) {
            throw ValidationException::withMessages(['invoice' => 'Invoices with payment history cannot be deleted. Cancel them instead.']);
        }

        $this->log($invoice, 'deleted', 'Invoice deleted before any payment was recorded.');
        $invoice->delete();
    }

    public function markSent(ManualInvoice $invoice, string $channel, string $destination, AdminUser $actor): void
    {
        $invoice->update([
            'sent_at' => now(),
            'last_sent_to' => $destination,
            'last_sent_channel' => $channel,
            'updated_by' => $actor->id,
        ]);

        $this->log($invoice, 'sent', 'Invoice sent via '.$channel.' to '.$destination);
    }

    public function publicUrl(ManualInvoice $invoice, int $days = 30): string
    {
        return URL::temporarySignedRoute(
            'manual-invoices.public.show',
            now()->addDays($days),
            ['token' => $invoice->public_token],
        );
    }

    /**
     * Validate and normalise an invoice payload. Returns database-ready values.
     */
    public function prepare(array $data, AdminUser $actor, ?ManualInvoice $existing = null): array
    {
        $canOverride = $this->canOverridePrice($actor);

        $rows = $data['items'] ?? [];
        if (! is_array($rows) || count($rows) === 0) {
            throw ValidationException::withMessages(['items' => 'Add at least one product to the invoice.']);
        }

        if (count($rows) > 200) {
            throw ValidationException::withMessages(['items' => 'An invoice may contain at most 200 product lines.']);
        }

        $items = [];
        $subtotal = 0.0;
        $hiddenChargeTotal = 0.0;

        foreach (array_values($rows) as $index => $row) {
            // Normalize empty strings to null for product_id and product_name
            $productId = $row['product_id'] ?? null;
            if ($productId === '') {
                $productId = null;
            }
            $productName = trim($row['product_name'] ?? '');
            if ($productName === '') {
                $productName = null;
            }

            if ($productId) {
                $product = Product::with('images')->find($productId);

                if (! $product) {
                    throw ValidationException::withMessages([
                        "items.$index.product_id" => 'Select a valid product from the catalogue.',
                    ]);
                }

                $quantity = (int) ($row['quantity'] ?? 0);
                if ($quantity < 1) {
                    throw ValidationException::withMessages([
                        "items.$index.quantity" => 'Quantity must be at least 1.',
                    ]);
                }

                if ($quantity > 100000) {
                    throw ValidationException::withMessages([
                        "items.$index.quantity" => 'Quantity is too large.',
                    ]);
                }

                // The marketplace embeds the charge in the price customers pay.
                // Use the catalogue's original price to choose the rate, then add
                // the charge to the pre-charge selling price. The submitted value
                // is the final customer price and is only trusted with override
                // permission; it never becomes the charge base.
                $cataloguePrice = round((float) $product->selling_price, 2);
                $chargeBase = round((float) $product->price, 2);
                $catalogueCustomerPrice = round($cataloguePrice + (float) $this->serviceCharge->chargeFor($chargeBase), 2);

                $submitted = $row['unit_price'] ?? null;
                $unitPrice = ($submitted === null || $submitted === '')
                    ? $catalogueCustomerPrice
                    : round((float) $submitted, 2);

                if ($unitPrice < 0) {
                    throw ValidationException::withMessages([
                        "items.$index.unit_price" => 'Unit price cannot be negative.',
                    ]);
                }

                if (abs($unitPrice - $catalogueCustomerPrice) > 0.009 && ! $canOverride) {
                    throw ValidationException::withMessages([
                        "items.$index.unit_price" => 'You are not authorised to change catalogue prices.',
                    ]);
                }

                $lineCharge = $this->serviceCharge->lineChargeFor($chargeBase, $quantity);
                $hiddenChargeTotal = round($hiddenChargeTotal + (float) $lineCharge, 2);

                $lineGross = round($unitPrice * $quantity, 2);
                $discount = round((float) ($row['discount_amount'] ?? 0), 2);

                if ($discount < 0) {
                    throw ValidationException::withMessages([
                        "items.$index.discount_amount" => 'Line discount cannot be negative.',
                    ]);
                }

                if ($discount > $lineGross + 0.009) {
                    throw ValidationException::withMessages([
                        "items.$index.discount_amount" => 'Line discount cannot exceed the line value.',
                    ]);
                }

                if ($discount > 0 && ! $canOverride) {
                    throw ValidationException::withMessages([
                        "items.$index.discount_amount" => 'You are not authorised to apply line discounts.',
                    ]);
                }

                $lineTotal = round($lineGross - $discount, 2);
                $subtotal = round($subtotal + $lineTotal, 2);

                $items[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'product_image' => $product->primary_image?->url,
                    'unit' => $product->unit,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'discount_amount' => $discount,
                    'line_total' => $lineTotal,
                    'is_active_product' => (bool) $product->is_active && $product->approval_status === 'approved',
                    'meta' => [
                        'service_charge' => $this->chargeMeta(
                            $chargeBase,
                            $cataloguePrice,
                            $quantity,
                            $unitPrice,
                            'catalogue',
                        ),
                    ],
                ];
            } else {
                // Manual product entry (not from catalogue)
                $name = $productName;
                if ($name === '' || $name === null) {
                    throw ValidationException::withMessages([
                        "items.$index.product_name" => 'Product name is required for manually entered products.',
                    ]);
                }

                $quantity = (int) ($row['quantity'] ?? 0);
                if ($quantity < 1) {
                    throw ValidationException::withMessages([
                        "items.$index.quantity" => 'Quantity must be at least 1.',
                    ]);
                }

                if ($quantity > 100000) {
                    throw ValidationException::withMessages([
                        "items.$index.quantity" => 'Quantity is too large.',
                    ]);
                }

                // A hand-typed line has no catalogue original price, so the
                // price the officer enters is the pre-charge base. The charge
                // is added to it and stored only in the item's internal meta.
                $baseSubmitted = $row['base_price'] ?? null;
                $priceSubmitted = $row['unit_price'] ?? null;
                $basePrice = round((float) ($baseSubmitted !== null && $baseSubmitted !== ''
                    ? $baseSubmitted
                    : ($priceSubmitted ?? 0)), 2);
                $chargeBase = $basePrice;

                if ($basePrice < 0) {
                    throw ValidationException::withMessages([
                        "items.$index.base_price" => 'Unit price cannot be negative.',
                    ]);
                }

                if ($basePrice === 0 && ! $canOverride) {
                    throw ValidationException::withMessages([
                        "items.$index.unit_price" => 'Unit price is required for manually entered products.',
                    ]);
                }

                // Always derive the customer price from the base. A client-
                // supplied unit_price is never trusted for a manual line.
                $unitPrice = round($basePrice + (float) $this->serviceCharge->chargeFor($chargeBase), 2);

                $lineCharge = $this->serviceCharge->lineChargeFor($chargeBase, $quantity);
                $hiddenChargeTotal = round($hiddenChargeTotal + (float) $lineCharge, 2);

                $lineGross = round($unitPrice * $quantity, 2);
                $discount = round((float) ($row['discount_amount'] ?? 0), 2);

                if ($discount < 0) {
                    throw ValidationException::withMessages([
                        "items.$index.discount_amount" => 'Line discount cannot be negative.',
                    ]);
                }

                if ($discount > $lineGross + 0.009) {
                    throw ValidationException::withMessages([
                        "items.$index.discount_amount" => 'Line discount cannot exceed the line value.',
                    ]);
                }

                if ($discount > 0 && ! $canOverride) {
                    throw ValidationException::withMessages([
                        "items.$index.discount_amount" => 'You are not authorised to apply line discounts.',
                    ]);
                }

                $lineTotal = round($lineGross - $discount, 2);
                $subtotal = round($subtotal + $lineTotal, 2);

                $items[] = [
                    'product_id' => null,
                    'product_name' => $name,
                    'product_sku' => trim($row['product_sku'] ?? '') ?: null,
                    'product_image' => null,
                    'unit' => trim($row['unit'] ?? '') ?: null,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'discount_amount' => $discount,
                    'line_total' => $lineTotal,
                    'is_active_product' => true,
                    'meta' => [
                        'service_charge' => $this->chargeMeta(
                            $chargeBase,
                            $basePrice,
                            $quantity,
                            $unitPrice,
                            'manual',
                        ),
                    ],
                ];
            }
        }

        $deliveryFee = round((float) ($data['delivery_fee'] ?? 0), 2);
        if ($deliveryFee < 0) {
            throw ValidationException::withMessages(['delivery_fee' => 'Delivery fee cannot be negative.']);
        }

        $discountType = in_array($data['discount_type'] ?? 'fixed', ManualInvoice::DISCOUNT_TYPES, true)
            ? $data['discount_type']
            : 'fixed';
        $discountValue = round((float) ($data['discount_value'] ?? 0), 2);

        if ($discountValue < 0) {
            throw ValidationException::withMessages(['discount_value' => 'Discount cannot be negative.']);
        }

        if ($discountType === 'percentage' && $discountValue > 100) {
            throw ValidationException::withMessages(['discount_value' => 'Discount percentage cannot exceed 100%.']);
        }

        $discountAmount = $discountType === 'percentage'
            ? round($subtotal * $discountValue / 100, 2)
            : $discountValue;

        $discountCap = round($subtotal + $deliveryFee, 2);
        if ($discountAmount > $discountCap + 0.009) {
            throw ValidationException::withMessages(['discount_value' => 'Discount cannot exceed the invoice value.']);
        }

        if ($discountValue > 0 && ! $canOverride) {
            throw ValidationException::withMessages(['discount_value' => 'You are not authorised to apply invoice discounts.']);
        }

        $grandTotal = round($subtotal + $deliveryFee - $discountAmount, 2);

        if ($grandTotal < 0) {
            throw ValidationException::withMessages(['discount_value' => 'The invoice total cannot be negative.']);
        }

        $invoiceDate = $data['invoice_date'] ?? now()->toDateString();
        $dueDate = $data['due_date'] ?? null;
        if (! $dueDate) {
            $dueDate = \Illuminate\Support\Carbon::parse($invoiceDate)->addDays(7)->toDateString();
        }

        if (\Illuminate\Support\Carbon::parse($dueDate)->lt(\Illuminate\Support\Carbon::parse($invoiceDate))) {
            throw ValidationException::withMessages(['due_date' => 'The due date cannot be before the invoice date.']);
        }

        return [
            'customer' => [
                'customer_id' => $data['customer_id'] ?? null,
                'create_customer' => (bool) ($data['create_customer'] ?? empty($data['customer_id'])),
                'customer_name' => trim((string) ($data['customer_name'] ?? '')),
                'customer_phone' => trim((string) ($data['customer_phone'] ?? '')),
                'customer_email' => trim((string) ($data['customer_email'] ?? '')),
                'delivery_address' => trim((string) ($data['delivery_address'] ?? '')),
                'delivery_state' => trim((string) ($data['delivery_state'] ?? '')),
                'delivery_city' => trim((string) ($data['delivery_city'] ?? '')),
                'delivery_lga' => trim((string) ($data['delivery_lga'] ?? '')),
                'customer_notes' => trim((string) ($data['customer_notes'] ?? '')),
            ],
            'invoice_date' => $invoiceDate,
            'due_date' => $dueDate,
            'items' => $items,
            'subtotal' => $subtotal,
            // Legacy columns are deliberately zero: the charge is embedded in
            // each line price and must never render as a separate total row.
            'service_charge_type' => 'fixed',
            'service_charge_value' => 0,
            'service_charge_amount' => 0,
            'delivery_fee' => $deliveryFee,
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'discount_amount' => $discountAmount,
            'grand_total' => $grandTotal,
            'embedded_service_charge_amount' => number_format($hiddenChargeTotal, 2, '.', ''),
            'service_charge_meta' => [
                'service_charge' => [
                    'mode' => 'embedded',
                    'total_amount' => number_format($hiddenChargeTotal, 2, '.', ''),
                    'rules' => $this->serviceChargeConfig->rules(),
                ],
            ],
            'notes' => trim((string) ($data['notes'] ?? '')),
            'terms' => trim((string) ($data['terms'] ?? '')),
        ];
    }

    private function assertFinancialsUnchanged(ManualInvoice $invoice, array $prepared): void
    {
        $same = abs((float) $invoice->grand_total - (float) $prepared['grand_total']) < 0.009
            && abs((float) $invoice->subtotal - (float) $prepared['subtotal']) < 0.009
            && abs((float) $invoice->delivery_fee - (float) $prepared['delivery_fee']) < 0.009
            && abs((float) $invoice->discount_amount - (float) $prepared['discount_amount']) < 0.009;

        $currentItems = $invoice->items()->get()->map(fn ($item) => [
            (int) $item->product_id,
            (int) $item->quantity,
            number_format((float) $item->unit_price, 2, '.', ''),
            number_format((float) $item->discount_amount, 2, '.', ''),
        ])->sortBy(fn ($row) => implode('|', $row))->values()->all();

        $newItems = collect($prepared['items'])->map(fn ($item) => [
            (int) $item['product_id'],
            (int) $item['quantity'],
            number_format((float) $item['unit_price'], 2, '.', ''),
            number_format((float) $item['discount_amount'], 2, '.', ''),
        ])->sortBy(fn ($row) => implode('|', $row))->values()->all();

        if (! $same || $currentItems !== $newItems) {
            throw ValidationException::withMessages([
                'items' => 'This invoice already has payments. Reverse the payments before changing products, prices or charges.',
            ]);
        }
    }

    /**
     * Internal audit trail for a charge the customer must never see as a line
     * item. It is stored on the item/invoice meta only.
     */
    private function chargeMeta(
        float $chargeBase,
        float $basePrice,
        int $quantity,
        float $customerUnitPrice,
        string $source,
    ): array {
        return [
            'mode' => 'embedded',
            'source' => $source,
            'base_price' => number_format($basePrice, 2, '.', ''),
            'charge_base_price' => number_format($chargeBase, 2, '.', ''),
            'rate_percent' => $this->serviceCharge->ratePercentFor($chargeBase),
            'charge_per_unit' => $this->serviceCharge->chargeFor($chargeBase),
            'line_charge' => $this->serviceCharge->lineChargeFor($chargeBase, $quantity),
            'customer_unit_price' => number_format($customerUnitPrice, 2, '.', ''),
        ];
    }

    /** Preserve unrelated invoice meta when embedded-charge totals change. */
    private function mergedChargeMeta(ManualInvoice $invoice, array $chargeMeta): array
    {
        $meta = is_array($invoice->meta) ? $invoice->meta : [];

        $meta['service_charge'] = $chargeMeta['service_charge'];

        return $meta;
    }

    private function replaceItems(ManualInvoice $invoice, array $items): void
    {
        $invoice->items()->delete();

        foreach ($items as $item) {
            ManualInvoiceItem::create(['manual_invoice_id' => $invoice->id] + $item);
        }
    }

    private function resolveCustomer(array $customer, AdminUser $actor): ?User
    {
        if (! empty($customer['customer_id'])) {
            return User::find($customer['customer_id']);
        }

        $phone = $customer['customer_phone'];
        $email = $customer['customer_email'];

        $existing = User::query()
            ->where('phone', $phone)
            ->when($email !== '', fn ($q) => $q->orWhere('email', $email))
            ->first();

        if ($existing) {
            return $existing;
        }

        if (! $customer['create_customer']) {
            return null;
        }

        $tierId = MembershipTier::query()->orderBy('id')->value('id');

        if (! $tierId) {
            $tierId = MembershipTier::create([
                'name' => 'General',
                'slug' => 'general',
                'annual_fee' => 0,
                'instant_food_pack_price' => 0,
                'is_active' => true,
                'sort_order' => 0,
            ])->id;
        }

        $parts = preg_split('/\s+/', $customer['customer_name'], 2) ?: [];
        $firstName = $parts[0] ?: 'Customer';
        $lastName = $parts[1] ?? 'Customer';

        $email = $email !== '' ? $email : $this->placeholderEmail($phone);

        return User::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => $phone,
            'password' => Str::random(40),
            'current_tier_id' => $tierId,
            'address' => $customer['delivery_address'] ?: null,
            'city' => $customer['delivery_city'] ?: null,
            'state' => $customer['delivery_state'] ?: null,
            'is_active' => false,
        ]);
    }

    private function placeholderEmail(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: Str::lower(Str::random(10));
        $email = 'offline+'.$digits.'@manual.foodchain.local';

        if (User::where('email', $email)->exists()) {
            $email = 'offline+'.$digits.'.'.Str::lower(Str::random(6)).'@manual.foodchain.local';
        }

        return $email;
    }

    private function uniquePublicToken(): string
    {
        do {
            $token = Str::random(48);
        } while (ManualInvoice::withTrashed()->where('public_token', $token)->exists());

        return $token;
    }

    public function log(ManualInvoice $invoice, string $action, ?string $description = null, array $changes = []): void
    {
        $adminId = auth('admin')->id();

        ManualInvoiceActivityLog::create([
            'manual_invoice_id' => $invoice->id,
            'admin_user_id' => $adminId,
            'action' => $action,
            'description' => $description,
            'changes' => $changes ?: null,
            'ip_address' => request()->ip(),
        ]);

        AuditService::log('manual_invoice.'.$action, $invoice, $changes, $description);
    }
}
