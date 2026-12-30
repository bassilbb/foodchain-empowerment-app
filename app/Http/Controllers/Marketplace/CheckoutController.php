<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\CartService;
use App\Services\Marketplace\CouponService;
use App\Services\Marketplace\MarketplaceDeliveryService;
use App\Services\Marketplace\OrderService;
use App\Services\Payments\PaymentMethodSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private CartService $cartService,
        private MarketplaceDeliveryService $deliveryService,
        private CouponService $couponService,
        private PaymentMethodSettings $paymentMethods,
        private \App\Services\Marketplace\StallionKingDeliveryService $stallionDelivery,
    ) {
    }

    public function index(Request $request)
    {
        $user = auth()->user();

        $data = $this->orderService->buildCheckoutData($user, $request->only([
            'coupon_code', 'delivery_state', 'delivery_lga', 'delivery_city', 'delivery_address', 'delivery_type', 'pickup_location',
            'black_butcher_delivery_location', 'black_butcher_total_weight',
            'stallion_axis_id', 'stallion_delivery_method',
        ]));

        if (! $data['success']) {
            return redirect()->route('marketplace.cart.index')->with('error', $data['message']);
        }

        // Only methods the administrator enabled (and that have the config
        // they need) are offered. Nothing is hard-coded here.
        $paymentMethods = $this->paymentMethods->enabledLabels();
        $defaultPaymentMethod = array_key_first($paymentMethods);
        $paymentDescriptions = [];
        foreach (array_keys($paymentMethods) as $methodKey) {
            $description = $this->paymentMethods->checkoutDescription($methodKey);
            if ($description !== null) {
                $paymentDescriptions[$methodKey] = $description;
            }
        }

        $stallionAxes = $this->stallionDelivery->axes();
        $stallionPickupLocations = $this->stallionDelivery->pickupLocations();

        return view('marketplace.checkout', [
            'data' => $data,
            'states' => $this->deliveryService->getStates(),
            'zones' => $this->deliveryService->getZones(),
            'pickupLocations' => \App\Models\PickupLocation::active()->get(),
            'stallionAxes' => $stallionAxes,
            'stallionPickupLocations' => $stallionPickupLocations,
            'deliveryTypes' => [
                'home_delivery' => 'Home Delivery',
                'express' => 'Express Delivery',
                'same_day' => 'Same-Day Delivery',
                'pickup' => 'Pickup Station',
                'community_delivery' => 'Community Delivery',
            ],
            'paymentMethods' => $paymentMethods,
            'paymentDescriptions' => $paymentDescriptions,
            'defaultPaymentMethod' => $defaultPaymentMethod,
            'bankTransferDetails' => $this->paymentMethods->bankTransferDetails(),
            'bankTransferEnabled' => $this->paymentMethods->isAvailable(PaymentMethodSettings::BANK_TRANSFER),
            'title' => 'Checkout',
        ]);
    }

    public function estimate(Request $request)
    {
        $request->validate([
            'state' => 'nullable|string',
            'delivery_state' => 'nullable|string',
            'lga' => 'nullable|string',
            'delivery_lga' => 'nullable|string',
            'city' => 'nullable|string',
            'delivery_city' => 'nullable|string',
            'delivery_address' => 'nullable|string',
            'delivery_type' => 'required|string',
            'pickup_location' => 'nullable|string',
            'black_butcher_delivery_location' => 'nullable|string|in:island,mainland',
            'black_butcher_total_weight' => 'nullable|numeric|min:0',
            'stallion_axis_id' => 'nullable|integer',
            'stallion_delivery_method' => 'nullable|string|in:bike,shuttle,van',
        ]);

        $user = auth()->user();
        $inputs = $request->only([
            'delivery_state', 'delivery_lga', 'delivery_city', 'delivery_address', 'delivery_type', 'pickup_location',
            'black_butcher_delivery_location', 'black_butcher_total_weight',
            'stallion_axis_id', 'stallion_delivery_method', 'coupon_code',
        ]);
        // Older clients (and the Black Butcher tests) post `state`/`lga`/`city`.
        // Normalise them so the service always reads one set of keys.
        $inputs['delivery_state'] = $inputs['delivery_state'] ?? $request->input('state');
        $inputs['delivery_lga'] = $inputs['delivery_lga'] ?? $request->input('lga');
        $inputs['delivery_city'] = $inputs['delivery_city'] ?? $request->input('city');

        $checkout = $this->orderService->buildCheckoutData($user, $inputs);

        if (! ($checkout['success'] ?? false)) {
            return response()->json(['success' => false, 'message' => $checkout['message'] ?? 'Unable to estimate delivery.'], 422);
        }

        $bbLocation = $request->input('black_butcher_delivery_location') ?? session('black_butcher_delivery_location');
        $bbLocation = $bbLocation ? strtolower(trim((string) $bbLocation)) : null;

        return response()->json([
            'success' => true,
            'delivery_fee' => (float) $checkout['shipping_fee'],
            'service_charge' => 0,
            'service_charge_rate' => 0,
            'estimated_days' => $checkout['estimated_delivery_date'] ?? null,
            'estimated_delivery_date' => $checkout['estimated_delivery_date'] ?? null,
            'total' => (float) $checkout['total'],
            'black_butcher_delivery_fee' => (float) ($checkout['black_butcher_delivery_fee'] ?? 0),
            'black_butcher_delivery_location' => $bbLocation,
            'black_butcher_message' => $checkout['black_butcher_delivery_info']['message'] ?? null,
            'stallion' => [
                'enabled' => (bool) ($checkout['has_stallion_delivery'] ?? false),
                'ready' => (bool) ($checkout['stallion_ready'] ?? false),
                'delivery_fee' => (float) ($checkout['stallion_delivery_fee'] ?? 0),
                'pickups' => $checkout['stallion_pickups'] ?? [],
                'quotes' => $checkout['stallion_quotes'] ?? [],
            ],
        ]);
    }
    public function applyCoupon(Request $request)
    {
        $request->validate(['coupon_code' => 'required|string']);

        $subtotal = $this->cartService->getSubtotal(auth()->user());
        $result = $this->couponService->validate($request->input('coupon_code'), $subtotal, auth()->user());

        if (! $result['valid']) {
            return response()->json(['success' => false, 'message' => $result['message']]);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'discount' => (float) $result['discount'],
            'code' => $request->input('coupon_code'),
        ]);
    }

    public function store(Request $request)
    {
        $enabled = array_keys($this->paymentMethods->enabledLabels());

        if (empty($enabled)) {
            return back()->withInput()->with(
                'error',
                'No payment method is currently available. Please contact support.'
            );
        }

        $request->validate([
            // Server-side enforcement: a disabled method cannot be posted even
            // by crafting a request or replaying an old checkout session.
            'payment_method' => ['required', 'string', Rule::in($enabled)],
            'wallet_amount' => 'nullable|numeric|min:0',
            'coupon_code' => 'nullable|string|max:50',
            'delivery_type' => 'required|in:home_delivery,express,same_day,pickup,community_delivery',
            'delivery_state' => 'required|string',
            'delivery_lga' => 'nullable|string',
            'delivery_address' => 'nullable|string|max:500',
            'delivery_city' => 'nullable|string|max:120',
            'pickup_location' => 'nullable|string|max:255',
            'delivery_notes' => 'nullable|string|max:1000',
            'note' => 'nullable|string|max:1000',
            'black_butcher_delivery_location' => 'nullable|string|in:island,mainland',
            'black_butcher_total_weight' => 'nullable|numeric|min:0',
            'stallion_axis_id' => 'nullable|integer',
            'stallion_delivery_method' => 'nullable|string|in:bike,shuttle,van',
        ], [
            'payment_method.in' => 'The selected payment method is not available. Please choose another method.',
        ]);

        $result = $this->orderService->placeOrder(auth()->user(), $request->all());

        if (! $result['success']) {
            return back()->withInput()->with('error', $result['message']);
        }

        if (! empty($result['authorization_url'])) {
            return redirect()->away($result['authorization_url']);
        }

        return redirect($result['redirect'])->with('success', $result['message']);
    }
}
