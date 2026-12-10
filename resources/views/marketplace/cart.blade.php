@extends('marketplace.layouts.app')

@section('content')
    <div class="mb-6 flex items-center justify-between gap-3 flex-wrap">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-600">Basket</p>
            <h1 class="text-2xl md:text-3xl font-extrabold text-gray-900">Shopping Cart</h1>
        </div>
        <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full px-3 py-1.5 text-xs font-semibold">{{ $cartItems->count() }} items</span>
    </div>

    @if ($cartItems->isEmpty())
        <div class="bg-white rounded-2xl shadow-[0_18px_45px_rgba(15,23,42,0.06)] border border-gray-100 p-16 text-center">
            <div class="text-6xl mb-4">🛒</div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">Your cart is empty</h3>
            <p class="text-sm text-gray-500 mb-6">Add some delicious food items to get started.</p>
            <a href="{{ route('marketplace.shop') }}" class="inline-block bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl px-8 py-3 shadow-lg shadow-emerald-600/20 transition-colors">Start Shopping</a>
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-3">
                @foreach ($cartItems as $item)
                    <div class="bg-white rounded-xl shadow-sm p-4 flex gap-4" data-cart-row="{{ $item->product_id }}">
                        <a href="{{ route('marketplace.product', $item->product->slug) }}" class="w-24 h-24 rounded-lg overflow-hidden bg-gray-50 shrink-0">
                            @if ($item->product->image)
                                <img src="{{ $item->product->image }}" alt="" class="w-full h-full object-cover" onerror="this.onerror=null;this.src='/images/product-placeholder.svg';">
                            @else
                                <div class="w-full h-full flex items-center justify-center text-emerald-300 font-bold text-2xl">{{ strtoupper(substr($item->product->name, 0, 1)) }}</div>
                            @endif
                        </a>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-start justify-between gap-2">
                                <a href="{{ route('marketplace.product', $item->product->slug) }}" class="text-sm font-semibold text-gray-800 hover:text-emerald-700 line-clamp-2">{{ $item->product->name }}</a>
                                <button type="button" class="remove-btn text-gray-400 hover:text-red-500 text-sm" data-product-id="{{ $item->product_id }}">✕</button>
                            </div>
                            <p class="text-xs text-gray-500 mt-0.5">₦{{ number_format(mp_price($item->product), 2) }} each</p>
                            <div class="flex items-center justify-between mt-3">
                                <div class="flex items-center border border-gray-200 rounded-lg">
                                    <button type="button" class="qty-btn w-8 h-8 text-gray-600 hover:bg-gray-50" data-product-id="{{ $item->product_id }}" data-delta="-1">−</button>
                                    <span class="qty-display w-10 text-center text-sm font-bold" data-product-id="{{ $item->product_id }}">{{ $item->quantity }}</span>
                                    <button type="button" class="qty-btn w-8 h-8 text-gray-600 hover:bg-gray-50" data-product-id="{{ $item->product_id }}" data-delta="1">+</button>
                                </div>
                                <p class="text-emerald-700 font-bold text-sm" data-line-total="{{ $item->product_id }}">₦{{ number_format(mp_price($item->product) * $item->quantity, 2) }}</p>
                            @php($weightInfo = $blackButcherItemWeights[$item->product_id] ?? null)
                            @if ($weightInfo && $weightInfo['unit_weight'] > 0)
                                <p class="text-xs text-gray-400 mt-1" data-weight-line="{{ $item->product_id }}">Weight: <span data-weight-unit>{{ rtrim(rtrim(number_format($weightInfo['unit_weight'], 2), '0'), '.') }}</span> kg × <span data-weight-qty>{{ $weightInfo['quantity'] }}</span> = <span data-weight-total>{{ rtrim(rtrim(number_format($weightInfo['total_weight'], 2), '0'), '.') }}</span> kg</p>
                            @endif
                            </div>
                            <form action="{{ route('marketplace.cart.save-for-later') }}" method="POST" class="mt-2">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                <button type="submit" class="text-xs text-emerald-700 hover:underline">Save for later</button>
                            </form>
                        </div>
                    </div>
                @endforeach

                {{-- Saved for later --}}
                @if ($savedItems->isNotEmpty())
                    <h3 class="font-bold text-gray-900 pt-4">Saved for Later ({{ $savedItems->count() }})</h3>
                    @foreach ($savedItems as $item)
                        <div class="bg-white rounded-xl shadow-sm p-4 flex gap-4 opacity-75">
                            <a href="{{ route('marketplace.product', $item->product->slug) }}" class="w-20 h-20 rounded-lg overflow-hidden bg-gray-50 shrink-0">
                                @if ($item->product->image)
                                    <img src="{{ $item->product->image }}" alt="" class="w-full h-full object-cover" onerror="this.onerror=null;this.src='/images/product-placeholder.svg';">
                                @endif
                            </a>
                            <div class="flex-1">
                                <a href="{{ route('marketplace.product', $item->product->slug) }}" class="text-sm font-semibold text-gray-800 line-clamp-2">{{ $item->product->name }}</a>
                                <p class="text-xs text-gray-500 mt-1">₦{{ number_format(mp_price($item->product), 2) }}</p>
                                <form action="{{ route('marketplace.cart.move-to-cart') }}" method="POST" class="mt-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                    <button type="submit" class="text-xs text-emerald-700 hover:underline">Move to cart</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>

            {{-- Summary --}}
            <div>
                <div class="bg-white rounded-2xl shadow-[0_18px_45px_rgba(15,23,42,0.06)] border border-gray-100 p-6 sticky top-24">
                    <h3 class="font-bold text-gray-900 mb-4">Order Summary</h3>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between text-gray-600"><span>Subtotal <span class="text-[10px] text-emerald-600 font-semibold uppercase tracking-wide">· {{ mp_state() }}</span></span><span id="subtotal-display">₦{{ number_format($subtotal, 2) }}</span></div>
                        @if ($hasBlackButcherProducts)
                            <div class="border-t border-gray-100 pt-3 space-y-2" id="bb-delivery-block">
                                <div class="flex justify-between text-gray-700 font-medium"><span>Black Butcher Total Weight</span><span id="bb-weight-display">{{ rtrim(rtrim(number_format($blackButcherTotalWeight, 2), '0'), '.') }} kg</span></div>
                                <div class="flex justify-between text-gray-700 font-medium"><span>Delivery Location</span>
                                    <select id="bb-delivery-location" class="border border-gray-200 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500" {{ $blackButcherDeliveryLocation ? '' : 'required' }}>
                                        <option value="" disabled {{ !$blackButcherDeliveryLocation ? 'selected' : '' }}>Select location</option>
                                        <option value="island" {{ $blackButcherDeliveryLocation === 'island' ? 'selected' : '' }}>Island</option>
                                        <option value="mainland" {{ $blackButcherDeliveryLocation === 'mainland' ? 'selected' : '' }}>Mainland</option>
                                    </select>
                                </div>
                                <div class="flex justify-between text-gray-700 font-medium" id="bb-delivery-fee-row">
                                    <span>Delivery Fee</span>
                                    <span id="bb-delivery-fee-display" class="{{ $blackButcherDeliveryFee == 0 ? 'text-emerald-600 font-bold' : '' }}">
                                        @if ($blackButcherDeliveryFee == 0 && $blackButcherDeliveryLocation)
                                            FREE DELIVERY
                                        @elseif ($blackButcherDeliveryLocation)
                                            ₦{{ number_format($blackButcherDeliveryFee, 2) }}
                                        @else
                                            Select location
                                        @endif
                                    </span>
                                </div>
                                <p id="bb-delivery-message" class="text-xs text-emerald-600 hidden"></p>
                                <p id="bb-location-error" class="text-xs text-red-600 hidden">Please select Island or Mainland before proceeding to checkout.</p>
                            </div>
                        @else
                            <div class="flex justify-between text-gray-600"><span>Delivery</span><span>Calculated at checkout</span></div>
                        @endif
                        <div class="flex justify-between text-gray-600"><span>Discounts</span><span>Applied at checkout</span></div>
                    </div>
                    <div class="border-t border-gray-100 mt-4 pt-4 flex justify-between items-center">
                        <span class="font-bold text-gray-900">Total</span>
                        <span class="font-extrabold text-emerald-700 text-lg" id="grand-total-display">₦{{ number_format($subtotal + ($blackButcherDeliveryFee ?? 0), 2) }}</span>
                    </div>
                    <a id="proceed-to-checkout-btn" href="{{ route('marketplace.checkout.index') }}" class="block mt-4 text-center bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl py-3.5 shadow-lg shadow-emerald-600/20 transition-colors">Proceed to Checkout</a>
                    <a href="{{ route('marketplace.shop') }}" class="block mt-2 text-center text-sm text-emerald-700 hover:underline">Continue shopping</a>
                    <div class="mt-4 bg-emerald-50 rounded-xl border border-emerald-200 p-3 text-xs text-emerald-800">
                        💰 <strong>Wallet balance:</strong>
                        @auth
                            ₦{{ number_format(auth()->user()->wallet_balance, 2) }}
                        @endauth
                    </div>
                </div>
            </div>
        </div>
    @endif

    @push('scripts')
    <script>
        async function postForm(url, data) {
            const fd = new FormData();
            Object.entries(data).forEach(([k, v]) => fd.append(k, v));
            fd.append('_token', '{{ csrf_token() }}');
            return fetch(url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
        }

        // Black Butcher delivery state
        window.hasBlackButcherProducts = {{ $hasBlackButcherProducts ? 'true' : 'false' }};

        function updateBlackButcherDelivery() {
            const locationSelect = document.getElementById('bb-delivery-location');
            if (!locationSelect) return;
            
            const location = locationSelect.value;
            if (!location) return;
            
            postForm('{{ route("marketplace.cart.delivery-location") }}', { location: location })
                .then(res => {
                    if (res.success) {
                        document.getElementById('bb-delivery-fee-display').textContent = 
                            res.is_free ? 'FREE DELIVERY' : '₦' + Number(res.delivery_fee).toLocaleString(undefined, { minimumFractionDigits: 2 });
                        document.getElementById('bb-delivery-fee-display').classList.toggle('text-emerald-600', res.is_free);
                        document.getElementById('bb-delivery-fee-display').classList.toggle('font-bold', res.is_free);
                        
                        if (res.message) {
                            const msgEl = document.getElementById('bb-delivery-message');
                            msgEl.textContent = res.message;
                            msgEl.classList.remove('hidden');
                        }
                        
                        document.getElementById('bb-weight-display').textContent = formatKg(res.total_weight) + ' kg';
                        
                        updateGrandTotal();
                    }
                });
        }

        function formatKg(value) {
            return Number(value).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 });
        }

        function refreshWeightDisplay(res) {
            if (!res) return;

            const totalWeight = typeof res.black_butcher_total_weight !== 'undefined'
                ? Number(res.black_butcher_total_weight)
                : null;

            if (totalWeight !== null) {
                const weightEl = document.getElementById('bb-weight-display');
                if (weightEl) {
                    weightEl.textContent = formatKg(totalWeight) + ' kg';
                }

                // Hide the delivery block once no Black Butcher items are left.
                const deliveryBlock = document.getElementById('bb-delivery-block');
                if (deliveryBlock) {
                    deliveryBlock.classList.toggle('hidden', totalWeight <= 0);
                }

                // No Black Butcher items means no Black Butcher fee: reset the
                // displayed fee so the grand total falls back to the subtotal.
                if (totalWeight <= 0) {
                    const feeEl = document.getElementById('bb-delivery-fee-display');
                    if (feeEl) {
                        feeEl.textContent = 'Select location';
                        feeEl.classList.remove('text-emerald-600', 'font-bold');
                    }
                    const msgEl = document.getElementById('bb-delivery-message');
                    if (msgEl) {
                        msgEl.textContent = '';
                        msgEl.classList.add('hidden');
                    }
                }

                window.hasBlackButcherProducts = totalWeight > 0;
            }

            // Keep each line's "Weight: x kg × qty = total kg" text in sync.
            if (res.black_butcher_items) {
                Object.entries(res.black_butcher_items).forEach(([pid, info]) => {
                    const line = document.querySelector(`[data-weight-line="${pid}"]`);
                    if (!line) return;
                    const unitEl = line.querySelector('[data-weight-unit]');
                    const qtyEl = line.querySelector('[data-weight-qty]');
                    const totalEl = line.querySelector('[data-weight-total]');
                    if (unitEl) unitEl.textContent = formatKg(info.unit_weight);
                    if (qtyEl) qtyEl.textContent = info.quantity;
                    if (totalEl) totalEl.textContent = formatKg(info.total_weight);
                });
            }
        }

        function updateGrandTotal() {
            const subtotal = parseFloat(document.getElementById('subtotal-display').textContent.replace(/[₦,]/g, ''));
            const feeEl = document.getElementById('bb-delivery-fee-display');
            let deliveryFee = 0;
            if (feeEl && !feeEl.textContent.includes('FREE') && !feeEl.textContent.includes('Select')) {
                deliveryFee = parseFloat(feeEl.textContent.replace(/[₦,]/g, ''));
            }
            document.getElementById('grand-total-display').textContent = '₦' + (subtotal + deliveryFee).toLocaleString(undefined, { minimumFractionDigits: 2 });
        }

        // Handle delivery location change
        const locationSelect = document.getElementById('bb-delivery-location');
        if (locationSelect) {
            locationSelect.addEventListener('change', () => {
                document.getElementById('bb-location-error')?.classList.add('hidden');
                updateBlackButcherDelivery();
            });
        }

        document.getElementById('proceed-to-checkout-btn')?.addEventListener('click', function(e) {
            if (locationSelect && !locationSelect.value) {
                e.preventDefault();
                const err = document.getElementById('bb-location-error');
                if (err) err.classList.remove('hidden');
                locationSelect.focus();
            }
        });
        document.querySelectorAll('.qty-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const pid = btn.dataset.productId;
                const current = parseInt(document.querySelector(`.qty-display[data-product-id="${pid}"]`).textContent);
                const next = Math.max(1, current + parseInt(btn.dataset.delta));
                if (next === current) return;
                const res = await postForm('{{ route("marketplace.cart.update") }}', { product_id: pid, quantity: next });
                if (res.success) {
                    // Use the server quantity in case it was clamped to available stock.
                    document.querySelector(`.qty-display[data-product-id="${pid}"]`).textContent = (typeof res.quantity !== 'undefined') ? res.quantity : next;
                    document.querySelector(`[data-line-total="${pid}"]`).textContent = '₦' + (res.line_total).toLocaleString(undefined, { minimumFractionDigits: 2 });
                    document.getElementById('subtotal-display').textContent = '₦' + Number(res.subtotal).toLocaleString(undefined, { minimumFractionDigits: 2 });
                    refreshWeightDisplay(res);
                    updateGrandTotal();
                    window.updateCartCount();
                    // Refresh Black Butcher delivery if applicable
                    if (window.hasBlackButcherProducts) {
                        updateBlackButcherDelivery();
                    }
                }
            });
        });

        document.querySelectorAll('.remove-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const pid = btn.dataset.productId;
                const res = await postForm('{{ route("marketplace.cart.remove") }}', { product_id: pid });
                if (res.success) {
                    document.querySelector(`[data-cart-row="${pid}"]`).remove();
                    document.getElementById('subtotal-display').textContent = '₦' + Number(res.subtotal).toLocaleString(undefined, { minimumFractionDigits: 2 });
                    refreshWeightDisplay(res);
                    updateGrandTotal();
                    window.updateCartCount();
                    // Refresh Black Butcher delivery if applicable
                    if (window.hasBlackButcherProducts) {
                        updateBlackButcherDelivery();
                    }
                }
            });
        });
    </script>
    @endpush
@endsection