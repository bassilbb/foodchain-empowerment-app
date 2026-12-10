<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\CartService;
use App\Services\Marketplace\MarketplaceDeliveryService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(
        private CartService $cartService,
        private MarketplaceDeliveryService $deliveryService,
    ) {
    }

    public function index()
    {
        $user = auth()->user();
        $cartItems = $this->cartService->getCart($user);
        $hasBlackButcher = $this->cartService->hasBlackButcherProducts($user);
        $blackButcherWeight = $hasBlackButcher ? $this->cartService->getBlackButcherTotalWeight($user) : 0;
        
        // Get saved delivery location from session
        $savedLocation = session('black_butcher_delivery_location');
        $deliveryFee = $hasBlackButcher && $savedLocation 
            ? $this->deliveryService->calculateBlackButcherDeliveryFee($savedLocation, $blackButcherWeight)['delivery_fee']
            : 0;

        return view('marketplace.cart', [
            'cartItems' => $cartItems,
            'savedItems' => $this->cartService->getSavedItems($user),
            'subtotal' => $this->cartService->getSubtotal($user),
            'cartCount' => $this->cartService->getCartCount($user),
            'title' => 'Shopping Cart',
            'hasBlackButcherProducts' => $hasBlackButcher,
            'blackButcherTotalWeight' => $blackButcherWeight,
            'blackButcherItemWeights' => $this->cartService->blackButcherItemWeights($user),
            'blackButcherDeliveryLocation' => $savedLocation,
            'blackButcherDeliveryFee' => $deliveryFee,
        ]);
    }

    public function add(Request $request)
    {
        $request->validate([
            'product_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:99',
        ]);

        $result = $this->cartService->add(auth()->user(), $request->integer('product_id'), $request->integer('quantity'));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($result);
        }

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    public function update(Request $request)
    {
        $request->validate([
            'product_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:99',
        ]);

        $result = $this->cartService->updateQuantity(auth()->user(), $request->integer('product_id'), $request->integer('quantity'));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($result);
        }

        return back()->with('success', $result['message']);
    }

    public function remove(Request $request)
    {
        $request->validate(['product_id' => 'required|integer']);

        $result = $this->cartService->remove(auth()->user(), $request->integer('product_id'));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($result);
        }

        return back()->with('success', $result['message']);
    }

    public function saveForLater(Request $request)
    {
        $request->validate(['product_id' => 'required|integer']);

        $this->cartService->saveForLater(auth()->user(), $request->integer('product_id'));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Item saved for later.');
    }

    public function moveToCart(Request $request)
    {
        $request->validate(['product_id' => 'required|integer']);

        $this->cartService->moveToCart(auth()->user(), $request->integer('product_id'));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Item moved to cart.');
    }

    public function count()
    {
        return response()->json(['count' => $this->cartService->getCartCount(auth()->user())]);
    }

    public function setBlackButcherDeliveryLocation(Request $request)
    {
        $request->validate([
            'location' => 'required|in:island,mainland',
        ]);

        $location = $request->string('location')->toString();
        
        // Store in session
        session(['black_butcher_delivery_location' => $location]);

        $user = auth()->user();
        $hasBlackButcher = $this->cartService->hasBlackButcherProducts($user);
        $blackButcherWeight = $hasBlackButcher ? $this->cartService->getBlackButcherTotalWeight($user) : 0;
        
        $deliveryInfo = $this->deliveryService->calculateBlackButcherDeliveryFee($location, $blackButcherWeight);

        return response()->json([
            'success' => true,
            'delivery_fee' => $deliveryInfo['delivery_fee'],
            'is_free' => $deliveryInfo['is_free'],
            'message' => $deliveryInfo['message'],
            'location' => $location,
            'total_weight' => $blackButcherWeight,
        ]);
    }
}
