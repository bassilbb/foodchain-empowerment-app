<?php

namespace App\Observers;

use App\Models\Marketplace\OrderItem;
use App\Services\ServiceCharge\ServiceChargeLedgerService;

/**
 * Keeps per-item charge snapshots in step with fulfilment changes.
 *
 * Vendors can cancel or return a single item without saving the parent order,
 * so observing orders alone would leave those charges marked as earned.
 */
class OrderItemServiceChargeObserver
{
    public function __construct(private ServiceChargeLedgerService $ledger)
    {
    }

    public function saved(OrderItem $item): void
    {
        $order = $item->order;

        if ($order) {
            $this->ledger->syncForOrder($order);
        }
    }
}
