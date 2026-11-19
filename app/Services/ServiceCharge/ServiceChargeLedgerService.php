<?php

namespace App\Services\ServiceCharge;

use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderItem;
use App\Models\ServiceChargeTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Writes and maintains the internal service charge ledger.
 *
 * Ledger rows are immutable snapshots: prices and rates are never recalculated
 * from the catalogue. Only revenue-recognition fields (status, refunds) move
 * as an order progresses through its payment/fulfilment lifecycle.
 */
class ServiceChargeLedgerService
{
    public function __construct(private ServiceChargeService $pricing)
    {
    }

    /**
     * Create the single ledger row for an order item. Safe to call repeatedly.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function record(OrderItem $item, array $snapshot, Order $order): ServiceChargeTransaction
    {
        $chargePerUnit = $this->pricing->decimal($snapshot['charge_per_unit'] ?? 0);
        $totalCharge = $this->pricing->decimal(
            bcmul($chargePerUnit, (string) max(0, $item->quantity), 4)
        );
        $unitPrice = $this->pricing->decimal($snapshot['adjusted_unit_price'] ?? $item->unit_price);
        $lineTotal = $this->pricing->decimal(
            bcmul($unitPrice, (string) max(0, $item->quantity), 4)
        );

        $transaction = ServiceChargeTransaction::firstOrCreate(
            ['order_item_id' => $item->id],
            [
                'order_id' => $order->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'product_sku' => $item->product_sku,
                'category_id' => $snapshot['category_id'] ?? null,
                'user_id' => $order->user_id,
                'original_unit_price' => $this->pricing->decimal($snapshot['original_price'] ?? 0),
                'service_charge_rate' => (float) ($snapshot['rate'] ?? 0),
                'rate_percent' => (float) ($snapshot['rate_percent'] ?? 0),
                'charge_per_unit' => $chargePerUnit,
                'quantity' => (int) $item->quantity,
                'total_service_charge' => $totalCharge,
                'adjusted_unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'order_number' => $order->order_number,
                'transaction_date' => $order->created_at ?? now(),
                'order_status' => $order->status,
                'payment_status' => $order->payment_status,
                'status' => ServiceChargeTransaction::STATUS_PENDING,
            ]
        );

        $this->syncForOrder($order);

        return $transaction;
    }

    /**
     * Bring all of an order's ledger rows in line with its current state.
     * Idempotent: repeated payment callbacks or status writes leave one row
     * per order item with the same figures.
     */
    public function syncForOrder(Order $order): void
    {
        $fresh = Order::find($order->id);

        if (! $fresh) {
            return;
        }

        $transactions = ServiceChargeTransaction::where('order_id', $fresh->id)->get();

        if ($transactions->isEmpty()) {
            return;
        }

        $itemStatuses = $fresh->items()->get(['id', 'status'])->keyBy('id');

        // Refunds are apportioned against charge-bearing product value only.
        // Delivery and other fees never attracted a charge, so they must not
        // dilute the share of the charge that is reversed.
        $chargeableSubtotal = max(
            0.0,
            (float) $transactions->sum(fn (ServiceChargeTransaction $row) => (float) $row->line_total)
                - (float) $fresh->coupon_discount
        );
        $refundAmount = max(0, (float) $fresh->refund_amount);
        $refundRatio = $chargeableSubtotal > 0 ? min(1.0, $refundAmount / $chargeableSubtotal) : 0.0;

        $isCancelled = $fresh->status === 'cancelled';
        $isRefunded = $fresh->status === 'refunded' || $fresh->payment_status === 'refunded';
        $isFullyRefunded = $isRefunded && ($refundAmount <= 0 || $refundRatio >= 0.999);
        // A partially paid order is not successful yet; keep its charge pending
        // until the outstanding balance is actually collected.
        $isPaid = $fresh->payment_status === 'paid';

        DB::transaction(function () use ($transactions, $fresh, $refundRatio, $isCancelled, $isRefunded, $isFullyRefunded, $isPaid, $itemStatuses) {
            foreach ($transactions as $transaction) {
                $charge = (float) $transaction->total_service_charge;
                $refunded = $charge * $refundRatio;
                $itemStatus = $itemStatuses->get($transaction->order_item_id)?->status;
                $itemNotFulfilled = in_array($itemStatus, ['cancelled', 'returned'], true);

                if ($isCancelled || $itemNotFulfilled) {
                    $status = ServiceChargeTransaction::STATUS_CANCELLED;
                    // Preserve any refund already recorded before cancellation;
                    // the money was returned even if the order later changed.
                    $reason = $itemNotFulfilled && ! $isCancelled
                        ? 'Order item not fulfilled'
                        : 'Order cancelled';
                } elseif ($isRefunded && $isFullyRefunded) {
                    $status = ServiceChargeTransaction::STATUS_REFUNDED;
                    $refunded = $charge;
                    $reason = 'Order refunded';
                } elseif ($isRefunded) {
                    // A partial refund keeps the charge earned, but reverses the
                    // same proportion of it that was returned to the customer.
                    $status = ServiceChargeTransaction::STATUS_EARNED;
                    $refunded = $charge * $refundRatio;
                    $reason = 'Partial order refund';
                } elseif ($isPaid) {
                    $status = ServiceChargeTransaction::STATUS_EARNED;
                    $reason = null;
                } else {
                    $status = ServiceChargeTransaction::STATUS_PENDING;
                    $reason = null;
                }

                $updates = [
                    'order_status' => $fresh->status,
                    'payment_status' => $fresh->payment_status,
                    'status' => $status,
                    'refunded_amount' => round($refunded, 2),
                    'reversal_reason' => $reason,
                ];

                if (in_array($status, [
                    ServiceChargeTransaction::STATUS_EARNED,
                    ServiceChargeTransaction::STATUS_REFUNDED,
                ], true) && $transaction->confirmed_at === null) {
                    $updates['confirmed_at'] = $fresh->paid_at ?: now();
                }

                $transaction->update($updates);
            }
        });
    }
}
