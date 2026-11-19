<?php

namespace App\Observers;

use App\Models\Marketplace\Order;
use App\Services\ServiceCharge\ServiceChargeLedgerService;

/**
 * Keeps the service charge ledger in sync with every order status change.
 *
 * All marketplace status transitions go through Order::updateStatus() or an
 * explicit payment_status update, both of which fire the saved event.
 */
class OrderServiceChargeObserver
{
    public function __construct(private ServiceChargeLedgerService $ledger)
    {
    }

    public function saved(Order $order): void
    {
        $this->ledger->syncForOrder($order);
    }
}
