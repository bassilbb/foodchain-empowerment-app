<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CartItem;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CartService
{
    public function getCart(User $user): \Illuminate\Support\Collection
    {
        return CartItem::with('product.category', 'product.images')
            ->where('user_id', $user->id)
            ->where('saved_for_later', false)
            ->get()
            ->filter(fn ($item) => $item->product);
    }

    public function getSavedItems(User $user): \Illuminate\Support\Collection
    {
        return CartItem::with('product.category', 'product.images')
            ->where('user_id', $user->id)
            ->where('saved_for_later', true)
            ->get()
            ->filter(fn ($item) => $item->product);
    }

    public function getCartCount(User $user): int
    {
        return CartItem::where('user_id', $user->id)
            ->where('saved_for_later', false)
            ->sum('quantity');
    }

    public function getSubtotal(User $user): float
    {
        return $this->getCart($user)->sum(fn ($item) => $this->priceFor($item->product) * $item->quantity);
    }

    public function priceFor(Product $product): float
    {
        return app(MarketplacePricingService::class)->priceFor($product);
    }

    public function add(User $user, int $productId, int $quantity = 1): array
    {
        $product = Product::active()->find($productId);

        if (! $product) {
            return ['success' => false, 'message' => 'Product not found.'];
        }

        if (! $product->isInStock() && ! ($product->meta['allow_backorder'] ?? false)) {
            return ['success' => false, 'message' => 'This product is out of stock.'];
        }

        $item = CartItem::firstOrCreate(
            ['user_id' => $user->id, 'product_id' => $product->id, 'saved_for_later' => false],
            ['quantity' => 0]
        );

        $newQuantity = $item->quantity + $quantity;

        if ($newQuantity > $product->stock_quantity && ! ($product->meta['allow_backorder'] ?? false)) {
            $newQuantity = max(1, $product->stock_quantity);
        }

        if ($product->stock_quantity <= 0 && ! ($product->meta['allow_backorder'] ?? false)) {
            return ['success' => false, 'message' => 'Not enough stock available.'];
        }

        $item->update(['quantity' => $newQuantity, 'saved_for_later' => false]);

        return [
            'success' => true,
            'message' => 'Added to cart.',
            'cart_count' => $this->getCartCount($user),
        ];
    }

    public function updateQuantity(User $user, int $productId, int $quantity): array
    {
        $item = CartItem::where('user_id', $user->id)
            ->where('product_id', $productId)
            ->where('saved_for_later', false)
            ->first();

        if (! $item) {
            return ['success' => false, 'message' => 'Item not in cart.'];
        }

        $quantity = max(1, $quantity);

        if ($quantity > $item->product->stock_quantity && ! ($item->product->meta['allow_backorder'] ?? false)) {
            $quantity = $item->product->stock_quantity;
        }

        $item->update(['quantity' => $quantity]);

        return [
            'success' => true,
            'message' => 'Cart updated.',
            'cart_count' => $this->getCartCount($user),
            'quantity' => $quantity,
            'line_total' => $this->priceFor($item->product) * $quantity,
            'subtotal' => $this->getSubtotal($user),
            'black_butcher_total_weight' => $this->getBlackButcherTotalWeight($user),
            'black_butcher_items' => $this->blackButcherItemWeights($user),
        ];
    }

    public function remove(User $user, int $productId): array
    {
        CartItem::where('user_id', $user->id)
            ->where('product_id', $productId)
            ->delete();

        return [
            'success' => true,
            'message' => 'Item removed from cart.',
            'cart_count' => $this->getCartCount($user),
            'subtotal' => $this->getSubtotal($user),
            'black_butcher_total_weight' => $this->getBlackButcherTotalWeight($user),
            'black_butcher_items' => $this->blackButcherItemWeights($user),
        ];
    }

    public function saveForLater(User $user, int $productId): array
    {
        $item = CartItem::where('user_id', $user->id)->where('product_id', $productId)->first();

        if ($item) {
            $item->update(['saved_for_later' => true]);
        }

        return [
            'success' => true,
            'message' => 'Saved for later.',
            'cart_count' => $this->getCartCount($user),
        ];
    }

    public function moveToCart(User $user, int $productId): array
    {
        $item = CartItem::where('user_id', $user->id)
            ->where('product_id', $productId)
            ->where('saved_for_later', true)
            ->first();

        if ($item) {
            $item->update(['saved_for_later' => false]);
        }

        return [
            'success' => true,
            'message' => 'Moved to cart.',
            'cart_count' => $this->getCartCount($user),
        ];
    }

    public function clear(User $user): void
    {
        CartItem::where('user_id', $user->id)->delete();
    }

    /**
     * Actual weight (in kg) of ONE unit of a product.
     *
     * Uses the product's own `weight` / `weight_unit` columns when they are
     * set. Many Black Butcher beef products (e.g. "Beef 10kg") were created
     * with those columns empty/null, so for Black Butcher products only,
     * weight is also read from the product name/unit — "10kg beef" = 10,
     * "5kg beef" = 5, "1kg beef" = 1. Without this fallback the Black
     * Butcher total weight came out as 0.00kg and free delivery (150kg+)
     * never triggered.
     *
     * The name fallback is deliberately limited to Black Butcher products:
     * other vendors' products (e.g. "Premium Rice 5kg" with no weight set)
     * must keep counting as 0kg for the standard delivery weight surcharge,
     * exactly as they did before.
     */
    public function unitWeightInKg(?Product $product): float
    {
        if (! $product) {
            return 0.0;
        }

        $weight = (float) ($product->weight ?? 0);

        if ($weight > 0) {
            $unit = strtolower(trim((string) ($product->weight_unit ?? 'kg')));

            return match (true) {
                in_array($unit, ['g', 'gram', 'grams'], true) => $weight / 1000,
                in_array($unit, ['t', 'tonne', 'tonnes', 'ton'], true) => $weight * 1000,
                default => $weight,
            };
        }

        if (! $this->isBlackButcherProduct($product)) {
            return 0.0;
        }

        foreach ([$product->name ?? '', $product->unit ?? ''] as $text) {
            if (preg_match('/(\d+(?:\.\d+)?)\s*(kg|kilograms?)\b/i', (string) $text, $m)) {
                return (float) $m[1];
            }
        }

        // Products sold by the kilogram ("Normal Beef", "Goat Meat", ...) store
        // the unit as "kg" with no separate weight, so one cart unit already
        // represents one kilogram. Without this the total weight stays at 0kg.
        $unit = strtolower(trim((string) ($product->unit ?? '')));
        if (in_array($unit, ['kg', 'kilogram', 'kilograms'], true)) {
            return 1.0;
        }

        return 0.0;
    }

    /**
     * Get total weight (kg) of Black Butcher products in cart:
     * each product's actual unit weight × quantity purchased, summed together.
     * e.g. 10 × 10kg units + 10 × 5kg units = 150kg.
     */
    public function getBlackButcherTotalWeight(User $user): float
    {
        return $this->getCart($user)
            ->filter(fn ($item) => $this->isBlackButcherProduct($item->product))
            ->sum(fn ($item) => $this->unitWeightInKg($item->product) * $item->quantity);
    }

    /**
     * Per-product weight data for Black Butcher cart rows, so the cart page
     * can refresh each line ("Weight: x kg × qty = total kg") without a reload.
     *
     * @return array<int, array{unit_weight: float, quantity: int, total_weight: float}>
     */
    public function blackButcherItemWeights(User $user): array
    {
        return $this->getCart($user)
            ->filter(fn ($item) => $this->isBlackButcherProduct($item->product))
            ->mapWithKeys(function ($item) {
                $unit = $this->unitWeightInKg($item->product);

                return [$item->product_id => [
                    'unit_weight' => $unit,
                    'quantity' => (int) $item->quantity,
                    'total_weight' => $unit * $item->quantity,
                ]];
            })
            ->all();
    }

    /**
     * Same total (kg) for an already-loaded cart collection.
     */
    public function totalWeightInKg(\Illuminate\Support\Collection $items, bool $blackButcherOnly = false): float
    {
        return $items
            ->filter(fn ($item) => $item->product && (! $blackButcherOnly || $this->isBlackButcherProduct($item->product)))
            ->sum(fn ($item) => $this->unitWeightInKg($item->product) * $item->quantity);
    }

    /**
     * Check if cart has any Black Butcher products.
     */
    public function hasBlackButcherProducts(User $user): bool
    {
        return $this->getCart($user)->contains(fn ($item) => $this->isBlackButcherProduct($item->product));
    }

    /**
     * Check if a product belongs to Black Butcher vendor.
     */
    public function isBlackButcherProduct(?Product $product): bool
    {
        return optional($product?->vendor)->slug === 'black-butcher';
    }

    public function isStallionEligibleProduct(?Product $product): bool
    {
        $vendor = $product?->vendor;
        return $vendor
            && ! $this->isBlackButcherProduct($product)
            && (bool) $vendor->stallion_enabled
            && ! empty($vendor->stallion_pickup_location_id);
    }

    public function hasStallionEligibleProducts(User $user): bool
    {
        return $this->getCart($user)->contains(fn ($item) => $this->isStallionEligibleProduct($item->product));
    }

    public function getStallionCartItems(User $user): \Illuminate\Support\Collection
    {
        return $this->getCart($user)->filter(fn ($item) => $this->isStallionEligibleProduct($item->product));
    }

    public function getLegacyDeliveryItems(User $user): \Illuminate\Support\Collection
    {
        return $this->getCart($user)->filter(fn ($item) => $item->product && ! $this->isBlackButcherProduct($item->product) && ! $this->isStallionEligibleProduct($item->product));
    }

    /**
     * Stallion items grouped by vendor pickup origin. Vendors sharing a pickup
     * location are delivered together under a single quote, so they are grouped
     * by pickup id while still listing every participating vendor.
     *
     * @return array<int, array{vendor: Vendor, vendors: \Illuminate\Support\Collection, pickup_location_id:int, items: \Illuminate\Support\Collection}>
     */
    public function stallionGroups(User $user): array
    {
        $groups = [];
        foreach ($this->getStallionCartItems($user) as $item) {
            $vendor = $item->product->vendor;
            $key = (int) $vendor->stallion_pickup_location_id;
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'vendor' => $vendor,
                    'vendors' => collect(),
                    'pickup_location_id' => $key,
                    'items' => collect(),
                ];
            }
            $groups[$key]['vendors']->put($vendor->id, $vendor);
            $groups[$key]['items']->push($item);
        }
        return $groups;
    }

    /**
     * Stallion-enabled vendors in the cart that have no pickup origin assigned.
     * These must block checkout: falling back to a legacy fee would charge an
     * arbitrary amount the customer never agreed to.
     *
     * @return \Illuminate\Support\Collection<int, Vendor>
     */
    public function stallionMisconfiguredVendors(User $user): \Illuminate\Support\Collection
    {
        return $this->getCart($user)
            ->map(fn ($item) => $item->product?->vendor)
            ->filter(fn ($vendor) => $vendor
                && strtolower((string) $vendor->slug) !== 'black-butcher'
                && (bool) $vendor->stallion_enabled
                && empty($vendor->stallion_pickup_location_id))
            ->unique('id')
            ->values();
    }
}
