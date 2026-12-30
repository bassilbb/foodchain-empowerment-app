<?php

namespace App\Services\Marketplace;

use App\Exceptions\ItemUnavailableException;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderItem;
use App\Models\Marketplace\Product;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\Payments\PaymentMethodSettings;
use App\Services\ServiceCharge\ServiceChargeLedgerService;
use App\Services\ServiceCharge\ServiceChargeService;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private CartService $cartService,
        private CouponService $couponService,
        private MarketplaceDeliveryService $deliveryService,
        private MarketplaceWalletService $walletService,
        private LoyaltyService $loyaltyService,
        private PaymentService $paymentService,
        private MarketplaceNotificationService $notificationService,
        private ServiceChargeService $serviceCharge,
        private ServiceChargeLedgerService $serviceChargeLedger,
        private StallionKingDeliveryService $stallionDelivery,
    ) {
    }

    public function buildCheckoutData(User $user, array $data): array
    {
        $cartItems = $this->cartService->getCart($user);
        $subtotal = $this->cartService->getSubtotal($user);

        if ($cartItems->isEmpty()) {
            return ['success' => false, 'message' => 'Your cart is empty.'];
        }

        $couponDiscount = 0.0;
        $couponId = null;
        $couponCode = null;

        if (! empty($data['coupon_code'])) {
            $couponResult = $this->couponService->applyToOrder($data['coupon_code'], $subtotal, $user);
            if ($couponResult['valid']) {
                $couponDiscount = $couponResult['coupon_discount'];
                $couponId = $couponResult['coupon_id'];
                $couponCode = $couponResult['coupon_code'];
            }
        }

        $weight = $this->cartService->totalWeightInKg($cartItems);

        // Calculate Black Butcher specific delivery if applicable
        $hasBlackButcherProducts = $this->cartService->hasBlackButcherProducts($user);
        $blackButcherTotalWeight = $hasBlackButcherProducts
            ? $this->cartService->getBlackButcherTotalWeight($user)
            : 0.0;
        $blackButcherDeliveryLocation = $data['black_butcher_delivery_location']
            ?? session('black_butcher_delivery_location');
        $blackButcherDeliveryLocation = $blackButcherDeliveryLocation
            ? strtolower(trim((string) $blackButcherDeliveryLocation))
            : null;
        $blackButcherDeliveryFee = 0.0;
        $blackButcherDeliveryInfo = null;

        if ($hasBlackButcherProducts) {
            if (! in_array($blackButcherDeliveryLocation, ['island', 'mainland'], true)) {
                return [
                    'success' => false,
                    'message' => 'Please select a delivery location (Island or Mainland) for Black Butcher products.',
                ];
            }

            $blackButcherDeliveryInfo = $this->deliveryService->calculateBlackButcherDeliveryFee(
                $blackButcherDeliveryLocation,
                $blackButcherTotalWeight
            );
            $blackButcherDeliveryFee = $blackButcherDeliveryInfo['delivery_fee'];
        }
        // A cart can sit for days, so warn about lines that have become
        // unbuyable before the shopper fills in the form.
        $unavailableItems = $cartItems
            ->filter(fn ($item) => ! $item->product
                || ! $item->product->is_active
                || ! $item->product->isApproved()
                || $item->product->stock_quantity < $item->quantity)
            ->map(fn ($item) => $item->product?->name ?? 'An item')
            ->values()
            ->all();

        // Stallion King delivery for eligible non-Black-Butcher vendors.
        $stallionGroups = $this->cartService->stallionGroups($user);
        $hasStallion = ! empty($stallionGroups);
        $stallionQuotes = [];
        $stallionDeliveryFee = 0.0;
        $stallionAxisId = $data['stallion_axis_id'] ?? null;
        $stallionMethod = $data['stallion_delivery_method'] ?? null;
        $deliveryType = $data['delivery_type'] ?? 'home_delivery';
        $deliveryState = $data['delivery_state'] ?? $data['state'] ?? 'Lagos';
        $isPickupType = in_array($deliveryType, ['pickup', 'community_delivery'], true);

        // A vendor that opted into Stallion but has no pickup origin assigned
        // must never be quietly priced with a legacy fee.
        if (! $isPickupType) {
            $misconfiguredVendors = $this->cartService->stallionMisconfiguredVendors($user);
            if ($misconfiguredVendors->isNotEmpty()) {
                return [
                    'success' => false,
                    'message' => 'Delivery is not configured for '
                        .$misconfiguredVendors->map(fn ($v) => $v->business_name ?: $v->name)->implode(', ')
                        .'. Please contact support.',
                ];
            }
        }

        $stallionPickups = [];
        foreach ($stallionGroups as $group) {
            $pickupName = \App\Models\Marketplace\StallionPickupLocation::find($group['pickup_location_id'])?->name;
            $stallionPickups[] = [
                'pickup_location_id' => $group['pickup_location_id'],
                'pickup_name' => $pickupName,
                'vendor_names' => $group['vendors']->map(fn ($v) => $v->business_name ?: $v->name)->values()->all(),
            ];
        }

        if ($hasStallion && ! $isPickupType) {
            foreach ($stallionGroups as $group) {
                $vendor = $group['vendor'];
                if (! $vendor->stallion_pickup_location_id) {
                    return ['success' => false, 'message' => 'Delivery is not configured for '.$vendor->name.'. Please contact support.'];
                }
                $quote = $this->stallionDelivery->quote([
                    'pickup_location_id' => $vendor->stallion_pickup_location_id,
                    'axis_id' => $stallionAxisId,
                    'neighborhood' => $data['delivery_lga'] ?? $data['delivery_city'] ?? null,
                    'address' => $data['delivery_address'] ?? null,
                    'lga' => $data['delivery_lga'] ?? null,
                    'city' => $data['delivery_city'] ?? null,
                    'delivery_method' => $stallionMethod,
                ]);
                $quote['vendor_id'] = $vendor->id;
                $quote['vendor_name'] = $vendor->business_name ?: $vendor->name;
                $stallionQuotes[] = $quote;

                if (! ($quote['success'] ?? false)) {
                    // keep quote for UI but do not silently price
                    $stallionDeliveryFee = 0.0;
                } else {
                    $stallionDeliveryFee += (float) $quote['total_fee'];
                }
            }
        }

        // Legacy zone delivery only for non-BB items that are NOT Stallion-enabled.
        $legacyItems = $this->cartService->getLegacyDeliveryItems($user);
        $legacyWeight = $this->cartService->totalWeightInKg($legacyItems);
        $legacySubtotal = $legacyItems->sum(fn ($item) => (float) ($item->product->effective_price ?? $item->product->price ?? 0) * $item->quantity);

        $zoneDeliveryEnabled = (string) \App\Models\Marketplace\StallionLogisticsSetting::get('zone_delivery_enabled', '1') === '1';
        $delivery = ($legacyItems->isNotEmpty() && $zoneDeliveryEnabled)
            ? $this->deliveryService->calculate([
                'state' => $deliveryState,
                'lga' => $data['delivery_lga'] ?? null,
                'delivery_type' => $data['delivery_type'] ?? 'home_delivery',
                'subtotal' => max(0, $legacySubtotal - $couponDiscount),
                'weight' => $legacyWeight,
                'user' => $user,
            ])
            : ['delivery_fee' => 0.0, 'estimated_delivery_date' => null];

        $legacyDeliveryFee = $isPickupType ? 0.0 : (float) ($delivery['delivery_fee'] ?? 0);
        $stallionDeliveryFee = $isPickupType ? 0.0 : $stallionDeliveryFee;
        $shippingFee = $legacyDeliveryFee + $blackButcherDeliveryFee + $stallionDeliveryFee;

        // The per-product charge is already embedded in the prices returned by
        // CartService/MarketplacePricingService. Keeping these legacy keys at
        // zero prevents any old template from double-counting it.
        $serviceChargeRate = 0;
        $serviceCharge = 0;
        $total = max(0, $subtotal - $couponDiscount + $shippingFee);

        $stallionReady = ! $hasStallion || $isPickupType || (! empty($stallionQuotes) && collect($stallionQuotes)->every(fn ($q) => $q['success'] ?? false));

        return [
            'success' => true,
            'cart_items' => $cartItems,
            'unavailable_items' => $unavailableItems,
            'subtotal' => round($subtotal, 2),
            'coupon_id' => $couponId,
            'coupon_code' => $couponCode,
            'coupon_discount' => round($couponDiscount, 2),
            'shipping_fee' => $shippingFee,
            'service_charge_rate' => $serviceChargeRate,
            'service_charge' => $serviceCharge,
            'service_charge_amount' => $serviceCharge,
            'estimated_delivery_date' => $delivery['estimated_delivery_date'] ?? null,
            'delivery_type' => $data['delivery_type'] ?? 'home_delivery',
            'total' => round($total, 2),
            'wallet_balance' => (float) $user->wallet_balance,
            'points_to_earn' => $this->loyaltyService->pointsForAmount($total),
            'has_black_butcher_products' => $hasBlackButcherProducts,
            'black_butcher_total_weight' => $blackButcherTotalWeight,
            'black_butcher_delivery_location' => $blackButcherDeliveryLocation,
            'black_butcher_delivery_fee' => $blackButcherDeliveryFee,
            'black_butcher_delivery_info' => $blackButcherDeliveryInfo,
            'has_stallion_delivery' => $hasStallion,
            'stallion_pickups' => $stallionPickups,
            'stallion_quotes' => $stallionQuotes,
            'stallion_delivery_fee' => round($stallionDeliveryFee, 2),
            'stallion_axis_id' => $stallionAxisId,
            'stallion_delivery_method' => $stallionMethod,
            'stallion_ready' => $stallionReady,
            'legacy_delivery_fee' => round($legacyDeliveryFee, 2),
        ];
    }

    public function placeOrder(User $user, array $data): array
    {
        $checkout = $this->buildCheckoutData($user, $data);

        if (! $checkout['success']) {
            return $checkout;
        }

        $paymentMethod = $data['payment_method'] ?? 'wallet';

        $deliveryType = $data['delivery_type'] ?? 'home_delivery';
        $isPickupType = in_array($deliveryType, ['pickup', 'community_delivery'], true);
        if (($checkout['has_stallion_delivery'] ?? false) && ! $isPickupType && ! ($checkout['stallion_ready'] ?? false)) {
            $message = collect($checkout['stallion_quotes'] ?? [])
                ->pluck('message')
                ->filter()
                ->first() ?? 'Please select a valid delivery area and delivery method for Stallion King delivery.';
            return ['success' => false, 'message' => $message];
        }

        // Enforce administrator-controlled availability at the service layer
        // as well, so direct service calls / stale sessions cannot bypass the
        // checkout validation.
        if (! app(PaymentMethodSettings::class)->isAvailable($paymentMethod)) {
            return [
                'success' => false,
                'message' => 'The selected payment method is not available. Please choose another method.',
            ];
        }

        $total = $checkout['total'];
        $walletBalance = (float) $user->wallet_balance;

        if (in_array($paymentMethod, ['wallet', 'wallet_cash', 'wallet_paystack'])) {
            $walletAmount = $paymentMethod === 'wallet'
                ? $total
                : (float) ($data['wallet_amount'] ?? 0);

            if ($paymentMethod === 'wallet' && $walletBalance < $total) {
                return [
                    'success' => false,
                    'message' => 'Insufficient wallet balance. Please top up your wallet or use another payment method.',
                ];
            }

            if ($paymentMethod !== 'wallet' && $walletAmount > $walletBalance) {
                return ['success' => false, 'message' => 'Wallet amount exceeds your available balance.'];
            }
        }

        try {
            $order = DB::transaction(function () use ($user, $data, $checkout, $paymentMethod, $isPickupType) {
                $order = Order::create([
                    'user_id' => $user->id,
                    'order_number' => Order::generateOrderNumber(),
                    'status' => 'pending',
                    'subtotal' => $checkout['subtotal'],
                    'discount_amount' => 0,
                    'shipping_fee' => $checkout['shipping_fee'],
                    'total' => $checkout['total'],
                    'service_charge_rate' => $checkout['service_charge_rate'] ?? 0,
                    'service_charge' => $checkout['service_charge'] ?? 0,
                    'service_charge_amount' => $checkout['service_charge_amount'] ?? 0,
                    'coupon_id' => $checkout['coupon_id'],
                    'coupon_code' => $checkout['coupon_code'],
                    'coupon_discount' => $checkout['coupon_discount'],
                    'payment_method' => $paymentMethod,
                    'payment_status' => $paymentMethod === 'cash' ? 'unpaid' : 'pending',
                    'delivery_type' => $checkout['delivery_type'],
                    'delivery_address' => $data['delivery_address'] ?? null,
                    'delivery_city' => $data['delivery_city'] ?? null,
                    'delivery_state' => $data['delivery_state'] ?? null,
                    'delivery_lga' => $data['delivery_lga'] ?? null,
                    'estimated_delivery_date' => $checkout['estimated_delivery_date'] ?? null,
                    'pickup_location' => $data['pickup_location'] ?? null,
                    'delivery_notes' => $data['delivery_notes'] ?? null,
                    'bulk_order_id' => $data['bulk_order_id'] ?? null,
                    'note' => $data['note'] ?? null,
                    'meta' => ['customer_note' => $data['note'] ?? null, 'pricing_state' => mp_state()],
                    'black_butcher_delivery_location' => $checkout['black_butcher_delivery_location'] ?? null,
                    'black_butcher_total_weight' => $checkout['black_butcher_total_weight'] ?? 0,
                    'black_butcher_delivery_fee' => $checkout['black_butcher_delivery_fee'] ?? 0,
                    'stallion_provider' => ($checkout['has_stallion_delivery'] ?? false) && ! $isPickupType ? StallionKingDeliveryService::PROVIDER : null,
                    'stallion_pickup_location_id' => $checkout['stallion_quotes'][0]['pickup_location']['id'] ?? null,
                    'stallion_pickup_location_name' => collect($checkout['stallion_quotes'] ?? [])->pluck('pickup_location.name')->filter()->unique()->implode(', ') ?: null,
                    'stallion_delivery_axis_id' => $checkout['stallion_quotes'][0]['axis']['id'] ?? null,
                    'stallion_delivery_axis_name' => $checkout['stallion_quotes'][0]['axis']['name'] ?? null,
                    'stallion_delivery_method' => $checkout['stallion_quotes'][0]['delivery_method'] ?? null,
                    'stallion_base_fee' => collect($checkout['stallion_quotes'] ?? [])->sum('base_fee') ?: null,
                    'stallion_surcharge_percent' => $checkout['stallion_quotes'][0]['surcharge_percent'] ?? null,
                    'stallion_surcharge_amount' => collect($checkout['stallion_quotes'] ?? [])->sum('surcharge_amount') ?: null,
                    'stallion_total_fee' => ($checkout['stallion_delivery_fee'] ?? 0) > 0 ? $checkout['stallion_delivery_fee'] : null,
                    'stallion_meta' => ($checkout['has_stallion_delivery'] ?? false) ? [
                        'quotes' => array_values($checkout['stallion_quotes'] ?? []),
                        'axis_id' => $checkout['stallion_axis_id'] ?? null,
                        'delivery_method' => $checkout['stallion_delivery_method'] ?? null,
                        'legacy_delivery_fee' => $checkout['legacy_delivery_fee'] ?? 0,
                    ] : null,
                ]);

                $verifiedSubtotal = 0.0;

                foreach ($checkout['cart_items'] as $item) {
                    $product = Product::where('id', $item->product_id)->lockForUpdate()->first();

                    // The cart can sit for days, so re-validate every line under
                    // a row lock at the moment of purchase. Without this the
                    // decrement below would happily drive stock negative and
                    // sell goods that no longer exist.
                    if (! $product || ! $product->is_active || ! $product->isApproved()) {
                        throw ItemUnavailableException::delisted($item->product?->name ?? 'An item');
                    }

                    if ($product->stock_quantity < $item->quantity) {
                        throw ItemUnavailableException::insufficientStock(
                            $product->name,
                            $item->quantity,
                            $product->stock_quantity
                        );
                    }

                    $unitPrice = app(MarketplacePricingService::class)->priceFor($product);
                    $lineTotal = $unitPrice * $item->quantity;
                    $verifiedSubtotal += $lineTotal;

                    $orderItem = OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'vendor_id' => $product->vendor_id,
                        'product_name' => $product->name,
                        'product_sku' => $product->sku,
                        'unit_price' => $unitPrice,
                        'quantity' => $item->quantity,
                        'discount_amount' => 0,
                        'total_price' => $lineTotal,
                        'status' => 'pending',
                    ]);

                    // Snapshot the charge from the product's ORIGINAL price at
                    // purchase time. Historical rows are never recalculated.
                    $snapshot = $this->serviceCharge->snapshotFor($product->price);
                    $snapshot['adjusted_unit_price'] = $this->serviceCharge->decimal($unitPrice);
                    $snapshot['category_id'] = $product->category_id;
                    $this->serviceChargeLedger->record($orderItem, $snapshot, $order);

                    $product->decrementStock($item->quantity);

                    $product->inventoryMovements()->create([
                        'vendor_id' => $product->vendor_id,
                        'type' => 'sale',
                        'quantity' => -$item->quantity,
                        'reason' => 'Order '.$order->order_number,
                        'changed_by_type' => User::class,
                        'changed_by_id' => $user->id,
                    ]);
                }

                $verifiedSubtotal = round($verifiedSubtotal, 2);
                $total = max(0, $verifiedSubtotal - (float) $checkout['coupon_discount'] + (float) $checkout['shipping_fee']);

                $order->update([
                    'subtotal' => $verifiedSubtotal,
                    'service_charge_rate' => 0,
                    'service_charge' => 0,
                    'service_charge_amount' => 0,
                    'total' => $total,
                ]);

                $order->updateStatus('pending', 'Order placed.');

                if ($checkout['coupon_id']) {
                    $this->couponService->markUsed(\App\Models\Marketplace\Coupon::find($checkout['coupon_id']));
                }

                // Wallet payments are applied inside the same transaction that
                // creates the order, so a failure (e.g. an insufficient-balance
                // race) rolls the whole thing back instead of leaving a committed
                // order with no payment record.
                if (in_array($paymentMethod, ['wallet', 'wallet_cash', 'wallet_paystack'])) {
                    $walletAmount = $paymentMethod === 'wallet'
                        ? $order->total
                        : (float) ($data['wallet_amount'] ?? 0);

                    $this->walletService->payWithWallet($user, $order, $walletAmount);
                    $order->refresh();

                    if ($paymentMethod === 'wallet_cash') {
                        $cashAmount = round($order->total - $walletAmount, 2);
                        $order->update([
                            'cash_amount' => $cashAmount,
                            'payment_status' => 'partially_paid',
                        ]);
                        $order->updateStatus('confirmed', 'Partial wallet payment. Balance payable on delivery.');
                    }

                    if ($paymentMethod === 'wallet_paystack') {
                        $remaining = round($order->total - $walletAmount, 2);

                        if ($remaining <= 0) {
                            $order->update(['payment_status' => 'paid']);
                            $order->updateStatus('paid', 'Payment received via wallet.');
                        } else {
                            $order->update(['payment_status' => 'partially_paid']);
                        }

                        $order->update(['meta' => array_merge($order->meta ?? [], ['remaining_paystack_amount' => max(0.0, $remaining)])]);
                    }
                }

                $this->cartService->clear($user);

                return $order;
            });

            if ($paymentMethod === 'cash') {
                $order->update(['payment_status' => 'unpaid']);
                $this->notificationService->orderPlaced($order);

                return [
                    'success' => true,
                    'message' => 'Order placed. You will pay cash on delivery.',
                    'order' => $order,
                    'redirect' => route('marketplace.orders.show', $order->id),
                ];
            }

            if ($paymentMethod === 'wallet') {
                $this->loyaltyService->awardForOrder($order);
                $this->notificationService->orderPlaced($order);
                $this->notificationService->paymentSuccessful($order);

                return [
                    'success' => true,
                    'message' => 'Order placed successfully and paid from wallet.',
                    'order' => $order,
                    'redirect' => route('marketplace.orders.show', $order->id),
                ];
            }

            if ($paymentMethod === 'wallet_cash') {
                $this->loyaltyService->awardForOrder($order);
                $this->notificationService->orderPlaced($order);
                $this->notificationService->paymentSuccessful($order);

                return [
                    'success' => true,
                    'message' => 'Order placed. Wallet deducted, balance payable on delivery.',
                    'order' => $order,
                    'redirect' => route('marketplace.orders.show', $order->id),
                ];
            }

            if ($paymentMethod === 'wallet_paystack') {
                $remaining = (float) ($order->meta['remaining_paystack_amount'] ?? round($order->total - (float) $order->wallet_amount, 2));

                if ($remaining <= 0) {
                    $this->loyaltyService->awardForOrder($order);
                    $this->notificationService->orderPlaced($order);
                    $this->notificationService->paymentSuccessful($order);

                    return [
                        'success' => true,
                        'message' => 'Order placed successfully and paid from wallet.',
                        'order' => $order,
                        'redirect' => route('marketplace.orders.show', $order->id),
                    ];
                }

                $payment = $this->paymentService->initializePayment(
                    $user,
                    'marketplace_order',
                    $remaining,
                    ['marketplace_order_id' => $order->id, 'order_number' => $order->order_number]
                );

                if ($payment['status'] === 'success') {
                    $order->update([
                        'payment_reference' => $payment['reference'],
                        'payment_id' => $payment['payment_id'],
                    ]);
                    $this->notificationService->orderPlaced($order);

                    return [
                        'success' => true,
                        'message' => 'Redirecting to payment gateway...',
                        'order' => $order,
                        'authorization_url' => $payment['authorization_url'],
                    ];
                }

                // Gateway could not be initialized: undo the wallet debit,
                // restock the items and cancel the order so no money or stock
                // is left dangling against an unpaid order.
                $this->refundWalletAndCancel($order, $user, (float) $order->wallet_amount);

                return [
                    'success' => false,
                    'message' => $payment['message'] ?? 'Payment initialization failed.',
                ];
            }

            if ($paymentMethod === 'paystack') {
                $payment = $this->paymentService->initializePayment(
                    $user,
                    'marketplace_order',
                    $order->total,
                    ['marketplace_order_id' => $order->id, 'order_number' => $order->order_number]
                );

                if ($payment['status'] === 'success') {
                    $order->update([
                        'payment_reference' => $payment['reference'],
                        'payment_id' => $payment['payment_id'],
                    ]);

                    return [
                        'success' => true,
                        'message' => 'Redirecting to payment gateway...',
                        'order' => $order,
                        'authorization_url' => $payment['authorization_url'],
                    ];
                }

                return [
                    'success' => false,
                    'message' => $payment['message'] ?? 'Payment initialization failed.',
                    'order' => $order,
                ];
            }

            if (in_array($paymentMethod, ['flutterwave', 'mono', 'bank_transfer', PaymentMethodSettings::PAYMENT_ON_DELIVERY], true)) {
                // Payment on Delivery stays Pending (never paid) until the
                // customer transfers on arrival and an admin verifies it.
                $order->update(['payment_status' => 'pending']);

                if ($paymentMethod === PaymentMethodSettings::PAYMENT_ON_DELIVERY) {
                    $this->notificationService->orderPlaced($order);

                    return [
                        'success' => true,
                        'message' => 'Order placed and saved to your dashboard. Pay by bank transfer when your goods are delivered, then submit your payment evidence for verification.',
                        'order' => $order,
                        'redirect' => route('marketplace.orders.show', $order),
                    ];
                }

                if ($paymentMethod === 'bank_transfer') {
                    $this->notificationService->orderPlaced($order);

                    return [
                        'success' => true,
                        'message' => 'Order placed. Please complete payment via bank transfer and your order will be confirmed.',
                        'order' => $order,
                        'redirect' => route('marketplace.orders.show', $order).'?bank_transfer=1',
                    ];
                }

                $payment = $this->paymentService->initializePayment(
                    $user,
                    'marketplace_order',
                    $order->total,
                    ['marketplace_order_id' => $order->id, 'order_number' => $order->order_number],
                    $paymentMethod
                );

                if ($payment['status'] === 'success') {
                    $order->update([
                        'payment_reference' => $payment['reference'],
                        'payment_id' => $payment['payment_id'],
                    ]);

                    return [
                        'success' => true,
                        'message' => 'Redirecting to '.ucfirst($paymentMethod).'...',
                        'order' => $order,
                        'authorization_url' => $payment['authorization_url'],
                    ];
                }

                $this->notificationService->orderPlaced($order);

                return [
                    'success' => true,
                    'message' => 'Order placed. Payment will be verified once received.',
                    'order' => $order,
                    'redirect' => route('marketplace.orders.show', $order->id),
                ];
            }

            return [
                'success' => false,
                'message' => 'Unsupported payment method.',
                'order' => $order,
            ];
        } catch (ItemUnavailableException $e) {
            // A stock/delisting loss is an expected outcome, not a fault: the
            // transaction has already rolled back, so report it plainly and let
            // the shopper adjust their cart.
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            report($e);

            return ['success' => false, 'message' => 'Unable to place order: '.$e->getMessage()];
        }
    }

    /**
     * Undo a wallet+card order whose card payment failed to initialize:
     * refund the wallet portion, restock the items and cancel the order.
     */
    private function refundWalletAndCancel(Order $order, User $user, float $walletAmount): void
    {
        if ($walletAmount > 0) {
            $this->walletService->credit($user, $order, $walletAmount, 'Refund for failed wallet+card payment on '.$order->order_number);
        }

        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                if ($item->product) {
                    $item->product->incrementStock($item->quantity);
                    $item->product->inventoryMovements()->create([
                        'vendor_id' => $item->vendor_id,
                        'type' => 'stock_in',
                        'quantity' => $item->quantity,
                        'reason' => 'Order cancelled: '.$order->order_number,
                    ]);
                }
            }

            $order->updateStatus('cancelled', 'Order cancelled: online payment was not completed.');
        });

        $this->notificationService->orderCancelled($order);
    }

    public function getOrder(User $user, int $orderId): ?Order
    {
        return Order::with(['items.product.images', 'user', 'statusHistories'])
            ->where('id', $orderId)
            ->where('user_id', $user->id)
            ->first();
    }

    public function getOrders(User $user): \Illuminate\Support\Collection
    {
        return Order::with('items')
            ->where('user_id', $user->id)
            ->latest()
            ->get();
    }

    public function cancelOrder(User $user, Order $order, ?string $reason = null): array
    {
        if ($order->user_id !== $user->id) {
            return ['success' => false, 'message' => 'You cannot cancel this order.'];
        }

        if (! $order->isCancellable()) {
            return ['success' => false, 'message' => 'This order can no longer be cancelled.'];
        }

        DB::transaction(function () use ($order, $reason) {
            foreach ($order->items as $item) {
                $item->product?->incrementStock($item->quantity);
                $item->product?->inventoryMovements()->create([
                    'vendor_id' => $item->vendor_id,
                    'type' => 'stock_in',
                    'quantity' => $item->quantity,
                    'reason' => 'Order cancelled: '.$order->order_number,
                ]);
            }

            if ($order->wallet_amount > 0 && in_array($order->payment_status, ['paid', 'partially_paid'])) {
                app(MarketplaceWalletService::class)->refund($order->user, $order, $order->wallet_amount, 'Refund for cancelled order '.$order->order_number);
            }

            if ($order->loyalty_points_earned > 0) {
                $points = $order->loyalty_points_earned;
                $order->user->update(['loyalty_points_balance' => max(0, $order->user->loyalty_points_balance - $points)]);
                \App\Models\Marketplace\LoyaltyPoint::create([
                    'user_id' => $order->user_id,
                    'points' => -$points,
                    'type' => 'adjust',
                    'description' => 'Points reversed for cancelled order '.$order->order_number,
                    'order_id' => $order->id,
                    'balance_after' => $order->user->loyalty_points_balance,
                ]);
                $order->update(['loyalty_points_earned' => 0]);
            }

            $order->updateStatus('cancelled', $reason ?? 'Cancelled by customer.');
            $this->notificationService->orderCancelled($order);
        });

        return ['success' => true, 'message' => 'Order cancelled successfully.'];
    }

    public function markDelivered(User $user, Order $order): array
    {
        if ($order->user_id !== $user->id || $order->status !== 'shipped') {
            return ['success' => false, 'message' => 'Unable to confirm delivery.'];
        }

        $order->updateStatus('delivered', 'Delivered - confirmed by customer.');
        $this->notificationService->orderDelivered($order);

        return ['success' => true, 'message' => 'Delivery confirmed. Enjoy your food!'];
    }

    public function reorder(User $user, Order $order): array
    {
        if ($order->user_id !== $user->id) {
            return ['success' => false, 'message' => 'Invalid order.'];
        }

        $added = 0;

        foreach ($order->items as $item) {
            $product = Product::active()->find($item->product_id);

            if (! $product || ! $product->isInStock()) {
                continue;
            }

            $result = $this->cartService->add($user, $product->id, $item->quantity);
            if ($result['success']) {
                $added++;
            }
        }

        if ($added === 0) {
            return ['success' => false, 'message' => 'None of the items could be reordered (out of stock).'];
        }

        return ['success' => true, 'message' => $added.' item(s) added to your cart.'];
    }

    public function requestReturn(User $user, Order $order, string $reason): array
    {
        if ($order->user_id !== $user->id || ! $order->isReturnable()) {
            return ['success' => false, 'message' => 'This order cannot be returned.'];
        }

        $order->update(['meta' => array_merge($order->meta ?? [], ['return_requested' => true, 'return_reason' => $reason, 'return_requested_at' => now()->toDateTimeString()])]);

        $this->notificationService->returnRequested($order);

        return ['success' => true, 'message' => 'Return request submitted. We will review and contact you.'];
    }

    /**
     * Submit (or replace) a customer review for a purchased order item.
     *
     * Reviews are created unapproved and moderated by an administrator, matching
     * the existing admin review workflow.
     */
    public function reviewItem(User $user, Order $order, OrderItem $item, array $data): array
    {
        if ($order->user_id !== $user->id) {
            return ['success' => false, 'message' => 'Invalid order.'];
        }

        if ($item->order_id !== $order->id) {
            return ['success' => false, 'message' => 'That item does not belong to this order.'];
        }

        if ($order->status !== 'delivered') {
            return ['success' => false, 'message' => 'You can only review items from delivered orders.'];
        }

        $review = \App\Models\Marketplace\Review::updateOrCreate(
            [
                'user_id' => $user->id,
                'order_item_id' => $item->id,
            ],
            [
                'product_id' => $item->product_id,
                'order_id' => $order->id,
                'rating' => (int) $data['rating'],
                'title' => $data['title'] ?? null,
                'comment' => $data['comment'] ?? null,
                'is_approved' => false,
            ]
        );

        $item->update(['review_id' => $review->id]);

        return ['success' => true, 'message' => 'Thank you! Your review has been submitted for approval.'];
    }

    public function confirmExternalPayment(Order $order, string $gateway, ?string $reference = null): array
    {
        if ($order->payment_status === 'paid') {
            return ['success' => true, 'message' => 'Order already paid.'];
        }

        if (in_array($order->payment_method, ['paystack', 'flutterwave', 'mono']) && $gateway !== $order->payment_method) {
            return ['success' => false, 'message' => 'Payment gateway mismatch.'];
        }

        DB::transaction(function () use ($order, $gateway, $reference) {
            $order->update([
                'payment_status' => 'paid',
                'payment_reference' => $reference ?: $order->payment_reference,
                'payment_gateway' => $gateway,
                'paid_at' => now(),
            ]);

            $order->updateStatus('confirmed', 'Payment received via '.$gateway.'.');

            $this->loyaltyService->awardForOrder($order);
        });

        $this->notificationService->paymentSuccessful($order);
        $this->notificationService->orderStatusChanged($order, 'confirmed');

        return ['success' => true, 'message' => 'Order payment confirmed.'];
    }

    public function downloadInvoice(Order $order)
    {
        return view('marketplace.orders.invoice', compact('order'));
    }
}
