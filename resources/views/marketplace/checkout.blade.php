@extends('marketplace.layouts.app')

@section('content')
    <div class="mb-6 flex items-center justify-between gap-3 flex-wrap">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-600">Checkout</p>
            <div class="flex items-center gap-2 text-sm text-gray-500">
                <a href="{{ route('marketplace.cart.index') }}" class="hover:text-emerald-700">Cart</a>
                <span>/</span>
                <span class="text-gray-800 font-medium">Secure payment</span>
            </div>
        </div>
        <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full px-3 py-1.5 text-xs font-semibold">Safe & encrypted</span>
    </div>

    @if (! empty($data['unavailable_items']))
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6">
            <p class="text-sm font-semibold text-amber-800">Some items can no longer be bought</p>
            <p class="text-sm text-amber-700 mt-1">
                {{ implode(', ', $data['unavailable_items']) }} {{ count($data['unavailable_items']) === 1 ? 'is' : 'are' }} sold out, delisted or
                below the quantity in your cart.
                <a href="{{ route('marketplace.cart.index') }}" class="font-semibold underline">Review your cart</a>
                before paying.
            </p>
        </div>
    @endif

    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
            <ul class="text-sm text-red-700 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('marketplace.checkout.store') }}" id="checkout-form">
        @csrf
        @if (isset($data['has_black_butcher_products']) && $data['has_black_butcher_products'])
            <input type="hidden" name="black_butcher_delivery_location" id="black-butcher-delivery-location" value="{{ $data['black_butcher_delivery_location'] ?? '' }}">
            <input type="hidden" name="black_butcher_total_weight" value="{{ $data['black_butcher_total_weight'] ?? 0 }}">
        @endif
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                {{-- Delivery --}}
                <div class="bg-white rounded-2xl shadow-[0_18px_45px_rgba(15,23,42,0.06)] border border-gray-100 p-6">
                    <h3 class="font-bold text-gray-900 mb-4">1. Delivery Details</h3>
                    @if (isset($data['has_black_butcher_products']) && $data['has_black_butcher_products'])
                        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 mb-6">
                            <p class="text-sm font-semibold text-emerald-800">Black Butcher Products in Cart</p>
                            <div class="grid grid-cols-2 gap-4 mt-2 text-sm">
                                <div>
                                    <span class="text-gray-500">Total Weight:</span>
                                    <span class="font-bold text-gray-900 ml-2">{{ rtrim(rtrim(number_format($data['black_butcher_total_weight'], 2), '0'), '.') }} kg</span>
                                </div>
                                <div>
                                    <span class="text-gray-500">Delivery Location:</span>
                                    <span class="font-bold text-gray-900 ml-2" id="bb-checkout-location-display">{{ $data['black_butcher_delivery_location'] ? ucfirst($data['black_butcher_delivery_location']) : 'Not selected' }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500">Delivery Fee:</span>
                                    <span class="font-bold text-gray-900 ml-2" id="bb-checkout-fee-display">{{ $data['black_butcher_delivery_fee'] > 0 ? '₦' . number_format($data['black_butcher_delivery_fee'], 2) : ($data['black_butcher_delivery_fee'] === 0 && $data['black_butcher_delivery_location'] ? 'FREE DELIVERY' : 'Select location in cart') }}</span>
                                </div>
                                @if ($data['black_butcher_delivery_info'] && $data['black_butcher_delivery_info']['message'])
                                    <div class="col-span-2 text-xs text-emerald-600 mt-1">{{ $data['black_butcher_delivery_info']['message'] }}</div>
                                @endif
                            </div>
                        </div>
                    @endif
                    @if (! empty($data['has_stallion_delivery']))
                        <div id="stallion-delivery-block" class="rounded-xl border border-sky-200 bg-sky-50 p-4 mb-6">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <p class="text-sm font-bold text-sky-900">Stallion King Delivery</p>
                                <span class="text-[11px] font-semibold uppercase tracking-wide text-sky-700">Stallion King Logistics</span>
                            </div>
                            <p class="text-xs text-sky-700 mt-1">These items travel from the vendor's Stallion pickup origin. Choose your delivery area and method; the fee updates instantly.</p>

                            <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="sm:col-span-2">
                                    <p class="text-xs font-semibold text-gray-500 uppercase mb-1">Pickup origin</p>
                                    <div class="space-y-1" id="stallion-pickup-list">
                                        @forelse ($data['stallion_pickups'] ?? [] as $pickup)
                                            <p class="text-sm text-gray-800">
                                                <span class="font-semibold">{{ $pickup['pickup_name'] ?? 'Not configured' }}</span>
                                                @if (! empty($pickup['vendor_names']))
                                                    <span class="text-gray-500">— {{ implode(', ', $pickup['vendor_names']) }}</span>
                                                @endif
                                            </p>
                                        @empty
                                            <p class="text-sm text-red-600">Pickup origin is not configured. Please contact support.</p>
                                        @endforelse
                                    </div>
                                </div>
                                <div>
                                    <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Stallion Delivery Area *</label>
                                    <select name="stallion_axis_id" id="stallion-axis-id" class="w-full text-sm rounded-lg border-gray-300 focus:border-sky-500 focus:ring-sky-500">
                                        <option value="">Select delivery area</option>
                                        @foreach ($stallionAxes as $axis)
                                            <option value="{{ $axis->id }}" @selected((string) old('stallion_axis_id', $data['stallion_axis_id'] ?? '') === (string) $axis->id)>{{ $axis->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Stallion Delivery Method *</label>
                                    <select name="stallion_delivery_method" id="stallion-method" class="w-full text-sm rounded-lg border-gray-300 focus:border-sky-500 focus:ring-sky-500">
                                        <option value="">Select method</option>
                                        @foreach (['bike' => 'Bike', 'shuttle' => 'Shuttle', 'van' => 'Van'] as $value => $label)
                                            <option value="{{ $value }}" @selected(old('stallion_delivery_method', $data['stallion_delivery_method'] ?? '') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <p class="text-[11px] text-gray-500 mt-1">A method surcharge is added to the base fee.</p>
                                </div>
                                <div class="sm:col-span-2">
                                    <div id="stallion-message" class="hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"></div>
                                    <div id="stallion-breakdown" class="mt-2 space-y-2"></div>
                                </div>
                            </div>
                        </div>
                    @endif
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Delivery Method *</label>
                            <select name="delivery_type" id="delivery-type" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500" required>
                                @foreach ($deliveryTypes as $key => $label)
                                    <option value="{{ $key }}" @selected(old('delivery_type', 'home_delivery') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">State *</label>
                            <select name="delivery_state" id="delivery-state" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500" required>
                                @php $defaultCheckoutState = in_array(mp_state(), $states, true) ? mp_state() : 'Lagos'; @endphp
                                @foreach ($states as $state)
                                    <option value="{{ $state }}" @selected((old('delivery_state') ?: $defaultCheckoutState) === $state)>{{ $state }}</option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-emerald-700 mt-1">Prices above reflect {{ mp_state() }}. Delivery state can be changed below.</p>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">LGA</label>
                            <input type="text" name="delivery_lga" value="{{ old('delivery_lga') }}" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500" placeholder="e.g. Ikeja">
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">City / Town</label>
                            <input type="text" name="delivery_city" value="{{ old('delivery_city') }}" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Delivery Address</label>
                            <textarea name="delivery_address" rows="2" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500" placeholder="House number, street, area">{{ old('delivery_address') }}</textarea>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Pickup Location (for pickup orders)</label>
                            <select name="pickup_location" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500">
                                <option value="">Select a pickup station</option>
                                @foreach ($pickupLocations as $loc)
                                    <option value="{{ $loc->name }} ({{ $loc->address ?? '' }})" @selected(old('pickup_location') === $loc->name)>{{ $loc->name }} @if ($loc->address) - {{ $loc->address }}@endif</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Delivery Notes (optional)</label>
                            <textarea name="delivery_notes" rows="2" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500">{{ old('delivery_notes') }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Payment --}}
                <div class="bg-white rounded-2xl shadow-[0_18px_45px_rgba(15,23,42,0.06)] border border-gray-100 p-6">
                    <h3 class="font-bold text-gray-900 mb-4">2. Choose payment method</h3>

                    @if (empty($paymentMethods))
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                            No payment method is currently available. Please contact support or try again later.
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($paymentMethods as $key => $label)
                                <label class="flex items-start gap-3 p-3 border-2 rounded-xl cursor-pointer transition-colors payment-option {{ old('payment_method', $defaultPaymentMethod) === $key ? 'border-emerald-600 bg-emerald-50' : 'border-gray-200 hover:border-emerald-300' }}" data-method="{{ $key }}">
                                    <input type="radio" name="payment_method" value="{{ $key }}" @checked(old('payment_method', $defaultPaymentMethod) === $key) class="mt-0.5 text-emerald-600 focus:ring-emerald-500" onchange="onPaymentChange(this.value)">
                                    <span class="flex-1">
                                        <span class="block text-sm font-semibold text-gray-800">{{ $label }}</span>
                                        @if (! empty($paymentDescriptions[$key]))
                                            <span class="block mt-1 text-xs text-gray-600 font-normal leading-relaxed">{{ $paymentDescriptions[$key] }}</span>
                                        @endif
                                    </span>
                                    @if ($key === 'wallet')
                                        <span class="ml-auto text-xs text-emerald-700 font-semibold">Balance: ₦{{ number_format($data['wallet_balance'], 2) }}</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>

                        {{-- Bank transfer details come from the admin configuration, never hard-coded. --}}
                        <div id="bank-transfer-details" class="{{ in_array(old('payment_method', $defaultPaymentMethod), ['bank_transfer', 'payment_on_delivery'], true) ? '' : 'hidden' }} mt-4 rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
                            @if ($bankTransferEnabled && $bankTransferDetails)
                                <p id="bank-transfer-heading" class="text-sm font-bold text-emerald-900">{{ old('payment_method', $defaultPaymentMethod) === 'payment_on_delivery' ? 'Pay by bank transfer when your goods are delivered. Transfer the exact order amount to:' : 'Transfer the exact order amount to:' }}</p>
                                <div class="mt-3 space-y-1.5 text-sm text-gray-700">
                                    <p><span class="font-semibold text-gray-900">Bank:</span> {{ $bankTransferDetails['bank_name'] }}</p>
                                    <p><span class="font-semibold text-gray-900">Account Name:</span> {{ $bankTransferDetails['account_name'] }}</p>
                                    <p class="flex items-center gap-2 flex-wrap">
                                        <span class="font-semibold text-gray-900">Account Number:</span>
                                        <span id="bank-account-number" class="font-mono font-bold text-gray-900">{{ $bankTransferDetails['account_number'] }}</span>
                                        <button type="button" id="copy-account-number" class="text-xs font-semibold text-emerald-700 border border-emerald-300 rounded-lg px-2.5 py-1 hover:bg-emerald-100 transition-colors">Copy Account Number</button>
                                    </p>
                                    <p><span class="font-semibold text-gray-900">Amount to Transfer:</span> <span class="font-bold text-emerald-700">₦{{ number_format($data['total'], 2) }}</span></p>
                                    <p><span class="font-semibold text-gray-900">Order Reference:</span> <span class="font-mono">Your order number (shown after you place the order)</span></p>
                                </div>
                                <p id="bank-transfer-note" class="mt-3 text-xs text-emerald-800">
                                    {{ old('payment_method', $defaultPaymentMethod) === 'payment_on_delivery' ? 'Your order stays Pending until you complete the bank transfer on arrival, submit your receipt/reference, and our administration team verifies the payment.' : 'Please transfer the exact amount. Your order is only confirmed after our administration team verifies the payment.' }}
                                </p>
                                @if (! empty($bankTransferDetails['instructions']))
                                    <p class="mt-2 text-xs text-gray-600">{{ $bankTransferDetails['instructions'] }}</p>
                                @endif
                            @else
                                <p class="text-sm text-amber-800">Bank transfer is currently unavailable. Please choose another payment method.</p>
                            @endif
                        </div>

                        <div id="wallet-amount-wrap" class="hidden mt-4">
                            <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Amount to pay from wallet (₦)</label>
                            <input type="number" name="wallet_amount" id="wallet-amount" min="0" max="{{ $data['wallet_balance'] }}" value="{{ old('wallet_amount', min($data['total'], $data['wallet_balance'])) }}" step="0.01" class="w-full sm:w-64 text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500">
                            <p class="text-xs text-gray-500 mt-1">Remaining balance is payable via card.</p>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Summary --}}
            <div>
                <div class="bg-white rounded-2xl shadow-[0_18px_45px_rgba(15,23,42,0.06)] border border-gray-100 p-6 sticky top-24">
                    <h3 class="font-bold text-gray-900 mb-4">Order Summary</h3>

                    <div class="space-y-2 max-h-64 overflow-y-auto mb-4">
                        @foreach ($data['cart_items'] as $item)
                            <div class="flex items-center gap-2 text-sm">
                                <span class="w-6 h-6 rounded bg-emerald-100 text-emerald-700 text-xs font-bold flex items-center justify-center">{{ $item->quantity }}</span>
                                <span class="text-gray-700 flex-1 line-clamp-1">{{ $item->product->name }}</span>
                                <span class="text-gray-500 font-medium">₦{{ number_format(mp_price($item->product) * $item->quantity, 2) }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between text-gray-600"><span>Subtotal</span><span>₦{{ number_format($data['subtotal'], 2) }}</span></div>
                        @if ($data['coupon_discount'] > 0)
                            <div class="flex justify-between text-emerald-600"><span>Coupon ({{ $data['coupon_code'] }})</span><span>-₦{{ number_format($data['coupon_discount'], 2) }}</span></div>
                        @endif
                        @if (isset($data['has_black_butcher_products']) && $data['has_black_butcher_products'])
                            <div class="border-t border-gray-100 pt-3 space-y-2">
                                <div class="flex justify-between text-gray-700 font-medium"><span>Black Butcher Total Weight</span><span>{{ rtrim(rtrim(number_format($data['black_butcher_total_weight'], 2), '0'), '.') }} kg</span></div>
                                <div class="flex justify-between text-gray-600"><span>Black Butcher Delivery ({{ ucfirst($data['black_butcher_delivery_location']) }})</span><span data-bb-checkout-fee>{{ $data['black_butcher_delivery_fee'] > 0 ? '₦' . number_format($data['black_butcher_delivery_fee'], 2) : 'FREE DELIVERY' }}</span></div>
                            </div>
                        @endif
                        @if (! empty($data['has_stallion_delivery']))
                            <div id="stallion-summary-row" class="flex justify-between text-gray-600">
                                <span>Stallion King delivery</span>
                                <span id="stallion-summary-fee">{{ $data['stallion_ready'] ? '₦' . number_format($data['stallion_delivery_fee'], 2) : 'Select area & method' }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between text-gray-600"><span>Delivery</span><span id="checkout-delivery-fee">₦{{ number_format($data['shipping_fee'], 2) }}</span></div>
                    </div>

                    <div class="border-t border-gray-100 mt-4 pt-4 flex justify-between items-center">
                        <span class="font-bold text-gray-900">Total</span>
                        <span class="font-extrabold text-emerald-700 text-lg" id="checkout-total">₦{{ number_format($data['total'], 2) }}</span>
                    </div>

                    <p class="text-xs text-gray-500 mt-2 flex items-center gap-1">
                        <span>⭐</span> You'll earn <strong>{{ $data['points_to_earn'] }} loyalty points</strong> on this order
                    </p>

                    <div class="mt-4">
                        <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Coupon Code</label>
                        <div class="flex gap-2">
                            <input type="text" name="coupon_code" value="{{ old('coupon_code') }}" class="flex-1 text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500" placeholder="e.g. FC10OFF">
                            <a href="{{ route('marketplace.checkout.index') }}" class="text-xs text-emerald-700 hover:underline self-center">refresh</a>
                        </div>
                    </div>

                    <div class="mt-4">
                        <label class="text-xs font-semibold text-gray-500 uppercase mb-1.5 block">Order Note (optional)</label>
                        <textarea name="note" rows="2" class="w-full text-sm rounded-lg border-gray-300 focus:border-emerald-500 focus:ring-emerald-500">{{ old('note') }}</textarea>
                    </div>

                    <button type="submit" id="place-order-btn" class="w-full mt-4 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl py-3.5 shadow-lg shadow-emerald-600/20 transition-colors">Place Order</button>
                    <p class="text-xs text-gray-400 text-center mt-2">By placing this order you agree to our terms and delivery policy.</p>
                </div>
            </div>
        </div>
    </form>

    @push('scripts')
    <script>
        function onPaymentChange(method) {
            document.querySelectorAll('.payment-option').forEach(el => {
                el.classList.toggle('border-emerald-600', el.dataset.method === method);
                el.classList.toggle('bg-emerald-50', el.dataset.method === method);
            });
            const wrap = document.getElementById('wallet-amount-wrap');
            if (wrap) {
                wrap.classList.toggle('hidden', !['wallet_cash', 'wallet_paystack'].includes(method));
            }
            const bankPanel = document.getElementById('bank-transfer-details');
            const bankHeading = document.getElementById('bank-transfer-heading');
            const bankNote = document.getElementById('bank-transfer-note');
            const isBankPayment = ['bank_transfer', 'payment_on_delivery'].includes(method);
            if (bankPanel) {
                bankPanel.classList.toggle('hidden', !isBankPayment);
            }
            if (bankHeading) {
                bankHeading.textContent = method === 'payment_on_delivery'
                    ? 'Pay by bank transfer when your goods are delivered. Transfer the exact order amount to:'
                    : 'Transfer the exact order amount to:';
            }
            if (bankNote) {
                bankNote.textContent = method === 'payment_on_delivery'
                    ? 'Your order stays Pending until you complete the bank transfer on arrival, submit your receipt/reference, and our administration team verifies the payment.'
                    : 'Please transfer the exact amount. Your order is only confirmed after our administration team verifies the payment.';
            }
        }

        const selectedPayment = document.querySelector('input[name="payment_method"]:checked');
        if (selectedPayment) {
            onPaymentChange(selectedPayment.value);
        }

        const copyBtn = document.getElementById('copy-account-number');
        if (copyBtn) {
            copyBtn.addEventListener('click', async function () {
                const number = document.getElementById('bank-account-number').textContent.trim();
                const original = copyBtn.textContent;

                try {
                    if (navigator.clipboard && window.isSecureContext) {
                        await navigator.clipboard.writeText(number);
                    } else {
                        const input = document.createElement('textarea');
                        input.value = number;
                        input.style.position = 'fixed';
                        input.style.opacity = '0';
                        document.body.appendChild(input);
                        input.select();
                        document.execCommand('copy');
                        document.body.removeChild(input);
                    }
                    copyBtn.textContent = 'Copied!';
                } catch (e) {
                    copyBtn.textContent = 'Copy failed';
                }

                setTimeout(() => { copyBtn.textContent = original; }, 2000);
            });
        }

        const deliveryType = document.getElementById('delivery-type');
        const deliveryState = document.getElementById('delivery-state');
        const deliveryLga = document.querySelector('input[name="delivery_lga"]');
        const deliveryCity = document.querySelector('input[name="delivery_city"]');
        const deliveryAddress = document.querySelector('textarea[name="delivery_address"]');
        const pickupLocationSelect = document.querySelector('select[name="pickup_location"]');
        const stallionBlock = document.getElementById('stallion-delivery-block');
        const stallionAxis = document.getElementById('stallion-axis-id');
        const stallionMethod = document.getElementById('stallion-method');
        const stallionBreakdown = document.getElementById('stallion-breakdown');
        const stallionMessage = document.getElementById('stallion-message');

        const STALLION_METHODS = ['bike', 'shuttle', 'van'];

        function money(amount) {
            return '₦' + Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function percent(value) {
            return Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
        }

        function isPickupDelivery(type) {
            return ['pickup', 'community_delivery'].includes(type);
        }

        function syncStallionVisibility() {
            const isPickup = isPickupDelivery(deliveryType.value);
            // Stallion pricing only applies to home/express/same-day delivery.
            if (stallionBlock) stallionBlock.classList.toggle('hidden', isPickup);
            const summaryRow = document.getElementById('stallion-summary-row');
            if (summaryRow) summaryRow.classList.toggle('hidden', isPickup);
        }

        function setStallionMethodAvailability(quotes) {
            if (!stallionMethod) return;

            const available = { bike: true, shuttle: true, van: true };
            let knowsAvailability = false;

            (quotes || []).forEach(quote => {
                if (!quote.available_methods) return;
                knowsAvailability = true;
                STALLION_METHODS.forEach(method => {
                    if (!quote.available_methods[method] || !quote.available_methods[method].available) {
                        available[method] = false;
                    }
                });
            });

            Array.from(stallionMethod.options).forEach(option => {
                if (!option.value) return;
                const isAvailable = !knowsAvailability || available[option.value];
                option.disabled = !isAvailable;
                if (!isAvailable && option.selected) {
                    stallionMethod.value = '';
                }
            });
        }

        function renderStallionBreakdown(stallion) {
            if (!stallionBreakdown) return;

            const quotes = (stallion && stallion.quotes) ? stallion.quotes : [];
            setStallionMethodAvailability(quotes);

            stallionBreakdown.innerHTML = quotes.map(quote => {
                const header = `<div class="flex justify-between gap-2 font-semibold text-gray-900">
                        <span>${quote.vendor_name || ''}</span>
                        <span class="text-xs font-normal text-gray-500">${quote.pickup_location?.name || ''} → ${quote.axis?.name || ''}</span>
                    </div>`;

                if (quote.success) {
                    return `<div class="rounded-lg bg-white border border-sky-100 p-3 text-sm">
                        ${header}
                        <div class="mt-2 space-y-1 text-gray-600">
                            <div class="flex justify-between"><span>Base fee</span><span>${money(quote.base_fee)}</span></div>
                            <div class="flex justify-between"><span>Surcharge (${percent(quote.surcharge_percent)}%)</span><span>${money(quote.surcharge_amount)}</span></div>
                            <div class="flex justify-between border-t border-gray-100 pt-1 font-bold text-sky-800"><span>Method total</span><span>${money(quote.total_fee)}</span></div>
                        </div>
                    </div>`;
                }

                return `<div class="rounded-lg bg-white border border-red-100 p-3 text-sm">
                    ${header}
                    <p class="text-xs text-red-600 mt-1">${quote.message || 'This route is unavailable.'}</p>
                </div>`;
            }).join('');

            if (stallionMessage) {
                const failures = quotes
                    .filter(quote => !quote.success && quote.message)
                    .map(quote => quote.message);

                if (failures.length) {
                    stallionMessage.textContent = failures[0];
                    stallionMessage.classList.remove('hidden');
                } else {
                    stallionMessage.classList.add('hidden');
                    stallionMessage.textContent = '';
                }
            }

            const summaryRow = document.getElementById('stallion-summary-row');
            const summaryFee = document.getElementById('stallion-summary-fee');
            if (summaryRow && summaryFee) {
                const showSummary = !!(stallion && stallion.enabled) && !isPickupDelivery(deliveryType.value);
                summaryRow.classList.toggle('hidden', !showSummary);
                if (showSummary) {
                    summaryFee.textContent = stallion.ready
                        ? money(stallion.delivery_fee)
                        : 'Select area & method';
                }
            }
        }

        async function updateDelivery() {
            const type = deliveryType.value;
            syncStallionVisibility();

            const payload = {
                delivery_state: deliveryState.value,
                delivery_type: type,
                delivery_lga: deliveryLga ? deliveryLga.value : '',
                delivery_city: deliveryCity ? deliveryCity.value : '',
                delivery_address: deliveryAddress ? deliveryAddress.value : '',
                pickup_location: pickupLocationSelect ? pickupLocationSelect.value : '',
                stallion_axis_id: (stallionAxis && !isPickupDelivery(type)) ? stallionAxis.value : '',
                stallion_delivery_method: (stallionMethod && !isPickupDelivery(type)) ? stallionMethod.value : '',
            };

            // Include Black Butcher delivery data if applicable
            const bbLocationInput = document.getElementById('black-butcher-delivery-location');
            if (bbLocationInput && bbLocationInput.value) {
                payload.black_butcher_delivery_location = bbLocationInput.value;
                payload.black_butcher_total_weight = document.querySelector('input[name="black_butcher_total_weight"]')?.value || 0;
            }

            const res = await fetch('{{ route("marketplace.checkout.estimate") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                body: JSON.stringify(payload)
            });

            let data = {};
            try {
                data = await res.json();
            } catch (e) {
                data = { success: false, message: 'Unable to update delivery pricing. Please try again.' };
            }

            if (!res.ok || data.success === false) {
                if (stallionMessage) {
                    stallionMessage.textContent = data.message || 'Unable to update delivery pricing. Please try again.';
                    stallionMessage.classList.remove('hidden');
                }
                return;
            }

            if (data.delivery_fee !== undefined) {
                document.getElementById('checkout-delivery-fee').textContent = money(data.delivery_fee);
            }
            // The server is the source of truth for the grand total.
            if (data.total !== undefined) {
                document.getElementById('checkout-total').textContent = money(data.total);
            }

            renderStallionBreakdown(data.stallion);

            // Update Black Butcher specific display if present in response
            if (data.black_butcher_delivery_fee !== undefined) {
                const feeText = data.black_butcher_delivery_fee > 0
                    ? money(data.black_butcher_delivery_fee)
                    : (data.black_butcher_delivery_fee === 0 ? 'FREE DELIVERY' : 'Select location in cart');

                document.querySelectorAll('#bb-checkout-fee-display, [data-bb-checkout-fee]').forEach(el => {
                    el.textContent = feeText;
                });
                if (data.black_butcher_delivery_location) {
                    const locEl = document.getElementById('bb-checkout-location-display');
                    if (locEl) locEl.textContent = data.black_butcher_delivery_location.charAt(0).toUpperCase() + data.black_butcher_delivery_location.slice(1);
                }
                if (data.black_butcher_message) {
                    let msgEl = document.getElementById('bb-checkout-message');
                    if (!msgEl) {
                        msgEl = document.createElement('div');
                        msgEl.id = 'bb-checkout-message';
                        msgEl.className = 'col-span-2 text-xs text-emerald-600 mt-1';
                        const grid = document.querySelector('#bb-checkout-location-display')?.closest('.grid');
                        if (grid) grid.appendChild(msgEl);
                    }
                    msgEl.textContent = data.black_butcher_message;
                }
            }
        }

        deliveryType.addEventListener('change', updateDelivery);
        deliveryState.addEventListener('change', updateDelivery);
        if (stallionAxis) stallionAxis.addEventListener('change', updateDelivery);
        if (stallionMethod) stallionMethod.addEventListener('change', updateDelivery);
        [deliveryLga, deliveryCity, deliveryAddress].forEach(el => {
            if (!el) return;
            el.addEventListener('change', updateDelivery);
            el.addEventListener('blur', updateDelivery);
        });
        if (pickupLocationSelect) pickupLocationSelect.addEventListener('change', updateDelivery);

        syncStallionVisibility();
        // Re-price immediately when the page is shown with a saved area/method.
        if ((stallionAxis && stallionAxis.value) || (stallionMethod && stallionMethod.value)) {
            updateDelivery();
        }
    </script>
    @endpush
@endsection
