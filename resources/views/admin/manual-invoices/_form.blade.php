{{--
    Shared create/edit form for manual invoices.
    All money is recalculated again on the server; this UI only previews totals.
--}}
@php
    $isEdit = isset($invoice) && $invoice;
    $financialsLocked = $financialsLocked ?? false;
    $initialItems = $isEdit
        ? $invoice->items->map(function ($item) {
            return [
                'product_id' => $item->product_id,
                'name' => $item->product_name,
                'sku' => $item->product_sku,
                'unit' => $item->unit,
                'image' => $item->product_image,
                'price' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
                'discount_amount' => (float) $item->discount_amount,
                'is_active' => (bool) $item->is_active_product,
            ];
        })->values()
        : collect();
@endphp

<style>
    .mi-form-grid { display: grid; grid-template-columns: 1.6fr 1fr; gap: 20px; align-items: start; }
    .mi-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 18px; padding: 22px; box-shadow: 0 8px 30px -18px rgba(15,23,42,.25); }
    .mi-card + .mi-card { margin-top: 18px; }
    .mi-card h3 { font-size: 15px; font-weight: 700; color: #0f172a; margin: 0 0 16px; display: flex; align-items: center; gap: 8px; }
    .mi-label { display: block; font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 6px; text-transform: uppercase; letter-spacing: .04em; }
    .mi-input, .mi-select, .mi-textarea { width: 100%; border: 1px solid #dbe3ea; border-radius: 10px; padding: 10px 12px; font-size: 14px; background: #fbfdfc; color: #0f172a; }
    .mi-input:focus, .mi-select:focus, .mi-textarea:focus { outline: none; border-color: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,.12); background: #fff; }
    .mi-input[readonly] { background: #f1f5f9; color: #64748b; }
    .mi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
    .mi-help { font-size: 11px; color: #94a3b8; margin-top: 4px; }
    .mi-error { font-size: 12px; color: #dc2626; margin-top: 4px; }
    .mi-items { width: 100%; border-collapse: collapse; }
    .mi-items th { text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; padding: 8px 6px; border-bottom: 1px solid #e2e8f0; }
    .mi-items td { padding: 8px 6px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .mi-item-name { font-weight: 600; color: #0f172a; font-size: 13px; }
    .mi-item-meta { font-size: 11px; color: #94a3b8; }
    .mi-thumb { width: 38px; height: 38px; border-radius: 8px; object-fit: cover; background: #f1f5f9; border: 1px solid #e2e8f0; }
    .mi-qty, .mi-price, .mi-discount { width: 100%; border: 1px solid #dbe3ea; border-radius: 8px; padding: 7px 8px; font-size: 13px; text-align: right; }
    .mi-remove { border: none; background: #fee2e2; color: #b91c1c; border-radius: 8px; width: 30px; height: 30px; cursor: pointer; font-size: 15px; line-height: 1; }
    .mi-btn-add { background: #10b981; color: #fff; border: none; border-radius: 8px; padding: 8px 16px; font-size: 13px; font-weight: 600; cursor: pointer; }
    .mi-btn-add:hover { background: #059669; }
    .mi-btn-cancel { background: #e2e8f0; color: #475569; border: none; border-radius: 8px; padding: 8px 16px; font-size: 13px; cursor: pointer; }
    .mi-btn-cancel:hover { background: #cbd5e1; }
    .mi-search-wrap { position: relative; }
    .mi-results { position: absolute; z-index: 40; left: 0; right: 0; top: calc(100% + 4px); background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 18px 40px -18px rgba(15,23,42,.4); max-height: 320px; overflow-y: auto; display: none; }
    .mi-results.open { display: block; }
    .mi-result { display: flex; gap: 10px; align-items: center; padding: 9px 12px; cursor: pointer; border-bottom: 1px solid #f8fafc; }
    .mi-result:hover { background: #f0fdf4; }
    .mi-result img { width: 34px; height: 34px; border-radius: 7px; object-fit: cover; background: #f1f5f9; }
    .mi-result-name { font-size: 13px; font-weight: 600; color: #0f172a; }
    .mi-result-meta { font-size: 11px; color: #64748b; }
    .mi-summary-line { display: flex; justify-content: space-between; font-size: 13px; color: #475569; padding: 6px 0; }
    .mi-summary-line.total { border-top: 2px solid #0f172a; margin-top: 8px; padding-top: 12px; font-size: 18px; font-weight: 800; color: #0f172a; }
    .mi-empty { padding: 24px; text-align: center; color: #94a3b8; font-size: 13px; border: 1px dashed #cbd5e1; border-radius: 12px; }
    .mi-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px; flex-wrap: wrap; }
    .mi-toggle { display: inline-flex; background: #f1f5f9; border-radius: 999px; padding: 3px; gap: 3px; }
    .mi-toggle button { border: none; background: transparent; padding: 6px 14px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #64748b; cursor: pointer; }
    .mi-toggle button.active { background: #fff; color: #0f766e; box-shadow: 0 2px 6px rgba(15,23,42,.12); }
    @media (max-width: 1100px) { .mi-form-grid { grid-template-columns: 1fr; } }
</style>

@if($errors->any())
<div class="alert alert-error" style="margin-bottom: 16px;">
    <div>
        <strong>Please fix the following:</strong>
        <ul style="margin: 8px 0 0 18px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
</div>
@endif

@if($financialsLocked)
<div class="alert alert-warning" style="margin-bottom: 16px;">
    <div>
        <strong>Financial details are locked.</strong>
        A payment has already been recorded against this invoice, so products, prices, charges and discounts cannot change.
        You can still update contact, delivery, due date and notes. Reverse the payments first if the invoice must change.
    </div>
</div>
@endif

<form method="POST" action="{{ $action }}" id="manualInvoiceForm" autocomplete="off">
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    <div class="mi-form-grid">
        <div>
            <div class="mi-card">
                <h3>
                    <svg style="width:18px;height:18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                    Customer
                </h3>

                <div class="mi-row" style="margin-bottom: 12px;">
                    <div>
                        <label class="mi-label">Existing customer</label>
                        <select id="customerSelect" class="mi-select">
                            <option value="">— Select or enter a new customer —</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}"
                                    data-name="{{ trim($customer->first_name.' '.$customer->last_name) }}"
                                    data-phone="{{ $customer->phone }}"
                                    data-email="{{ $customer->email }}"
                                    data-address="{{ $customer->address }}"
                                    data-city="{{ $customer->city }}"
                                    data-state="{{ $customer->state }}"
                                    {{ (string) old('customer_id', $isEdit ? $invoice->customer_id : '') === (string) $customer->id ? 'selected' : '' }}>
                                    {{ trim($customer->first_name.' '.$customer->last_name) }} — {{ $customer->phone }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="customer_id" id="customerId" value="{{ old('customer_id', $isEdit ? $invoice->customer_id : '') }}">
                        <div class="mi-help">Pick an existing record or leave blank to register a new offline customer.</div>
                    </div>
                </div>

                <div class="mi-row">
                    <div>
                        <label class="mi-label">Customer name <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="customer_name" id="customerName" class="mi-input" required value="{{ old('customer_name', $isEdit ? $invoice->customer_name : '') }}" placeholder="e.g. Adaeze Okafor">
                        @error('customer_name')<div class="mi-error">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="mi-label">Phone <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="customer_phone" id="customerPhone" class="mi-input" required value="{{ old('customer_phone', $isEdit ? $invoice->customer_phone : '') }}" placeholder="0803 000 0000">
                        @error('customer_phone')<div class="mi-error">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="mi-label">Email (for sending)</label>
                        <input type="email" name="customer_email" id="customerEmail" class="mi-input" value="{{ old('customer_email', $isEdit ? $invoice->customer_email : '') }}" placeholder="name@example.com">
                        @error('customer_email')<div class="mi-error">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="mi-row" style="margin-top: 12px;">
                    <div>
                        <label class="mi-label">Delivery address</label>
                        <input type="text" name="delivery_address" id="deliveryAddress" class="mi-input" value="{{ old('delivery_address', $isEdit ? $invoice->delivery_address : '') }}" placeholder="Street, area">
                    </div>
                    <div>
                        <label class="mi-label">City</label>
                        <input type="text" name="delivery_city" id="deliveryCity" class="mi-input" value="{{ old('delivery_city', $isEdit ? $invoice->delivery_city : '') }}">
                    </div>
                    <div>
                        <label class="mi-label">State</label>
                        <input type="text" name="delivery_state" id="deliveryState" class="mi-input" value="{{ old('delivery_state', $isEdit ? $invoice->delivery_state : '') }}">
                    </div>
                    <div>
                        <label class="mi-label">LGA</label>
                        <input type="text" name="delivery_lga" class="mi-input" value="{{ old('delivery_lga', $isEdit ? $invoice->delivery_lga : '') }}">
                    </div>
                </div>

                <div style="margin-top: 12px;">
                    <label class="mi-label">Customer notes</label>
                    <textarea name="customer_notes" class="mi-textarea" rows="2" placeholder="Delivery instructions, landmarks, preferred time...">{{ old('customer_notes', $isEdit ? $invoice->customer_notes : '') }}</textarea>
                </div>
            </div>

            <div class="mi-card">
                <h3>
                    <svg style="width:18px;height:18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                    Products
                </h3>

                <div class="mi-search-wrap">
                    <label class="mi-label">Search catalogue</label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" id="productSearch" class="mi-input" placeholder="Type a product name, SKU or barcode…" autocomplete="off" {{ $financialsLocked ? 'disabled' : '' }} style="flex:1;">
                        <button type="button" id="toggleManualEntryBtn" class="mi-btn-add" {{ $financialsLocked ? 'disabled' : '' }} style="padding:8px 14px;">Add manually</button>
                    </div>
                    <div class="mi-results" id="productResults"></div>
                    <div class="mi-help">Prices come from the catalogue. Only users with invoice-edit permission may override them.</div>
                </div>

                {{-- Manual product entry --}}
                <div id="manualProductEntry" class="mi-row" style="margin-top: 12px; display: none;">
                    <div>
                        <label class="mi-label">Product name <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="manualProductName" class="mi-input" placeholder="e.g. Custom Item">
                    </div>
                    <div>
                        <label class="mi-label">SKU / code</label>
                        <input type="text" id="manualProductSku" class="mi-input" placeholder="Optional">
                    </div>
                    <div>
                        <label class="mi-label">Unit</label>
                        <input type="text" id="manualProductUnit" class="mi-input" placeholder="e.g. kg, pack">
                    </div>
                    <div>
                        <label class="mi-label">Unit price (₦)</label>
                        <input type="number" step="0.01" min="0" id="manualProductPrice" class="mi-input" placeholder="0.00">
                    </div>
                    <div style="display:flex;align-items:end;gap:8px;">
                        <button type="button" id="addManualProductBtn" class="mi-btn-add">Add product</button>
                        <button type="button" id="cancelManualProductBtn" class="mi-btn-cancel">Cancel</button>
                    </div>
                </div>
                <div class="mi-help" style="margin-top:6px;">Enter a product not in the catalogue. Price and details are saved exactly as entered.</div>

                <div id="itemsEmpty" class="mi-empty" style="margin-top: 14px;">No products added yet. Search above to add the first line.</div>

                <div style="overflow-x: auto; margin-top: 8px;">
                    <table class="mi-items" id="itemsTable" style="display: none;">
                        <thead>
                            <tr>
                                <th style="min-width: 190px;">Product</th>
                                <th style="width: 80px;">Qty</th>
                                <th style="width: 120px;">Unit price</th>
                                <th style="width: 120px;">Line discount</th>
                                <th style="width: 110px; text-align: right;">Line total</th>
                                <th style="width: 40px;"></th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody"></tbody>
                    </table>
                </div>
            </div>

            <div class="mi-card">
                <h3>
                    <svg style="width:18px;height:18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"></path></svg>
                    Notes &amp; terms
                </h3>
                <div>
                    <label class="mi-label">Internal / customer notes</label>
                    <textarea name="notes" class="mi-textarea" rows="2" placeholder="Visible on the invoice">{{ old('notes', $isEdit ? $invoice->notes : '') }}</textarea>
                </div>
                <div style="margin-top: 12px;">
                    <label class="mi-label">Terms &amp; conditions</label>
                    <textarea name="terms" class="mi-textarea" rows="4">{{ old('terms', $isEdit ? $invoice->terms : \App\Services\ManualInvoiceService::DEFAULT_TERMS) }}</textarea>
                </div>
            </div>
        </div>

        <div>
            <div class="mi-card">
                <h3>
                    <svg style="width:18px;height:18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    Invoice details
                </h3>
                <div class="mi-row">
                    <div>
                        <label class="mi-label">Invoice date <span style="color:#dc2626;">*</span></label>
                        <input type="date" name="invoice_date" id="invoiceDate" class="mi-input" required value="{{ old('invoice_date', $isEdit ? optional($invoice->invoice_date)->toDateString() : now()->toDateString()) }}">
                        @error('invoice_date')<div class="mi-error">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="mi-label">Due date</label>
                        <input type="date" name="due_date" id="dueDate" class="mi-input" value="{{ old('due_date', $isEdit ? optional($invoice->due_date)->toDateString() : now()->addDays(7)->toDateString()) }}">
                        @error('due_date')<div class="mi-error">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="mi-card">
                <h3>
                    <svg style="width:18px;height:18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 10v1"></path></svg>
                    Charges &amp; discounts
                </h3>

                <div style="margin-bottom: 12px;">
                    <label class="mi-label">Service charge</label>
                    <div style="display: flex; gap: 8px;">
                        <div class="mi-toggle" data-toggle="service">
                            <button type="button" data-type="fixed" class="{{ old('service_charge_type', $isEdit ? $invoice->service_charge_type : 'fixed') === 'fixed' ? 'active' : '' }}">Fixed</button>
                            <button type="button" data-type="percentage" class="{{ old('service_charge_type', $isEdit ? $invoice->service_charge_type : 'fixed') === 'percentage' ? 'active' : '' }}">%</button>
                        </div>
                        <input type="hidden" name="service_charge_type" id="serviceChargeType" value="{{ old('service_charge_type', $isEdit ? $invoice->service_charge_type : 'fixed') }}">
                        <input type="number" step="0.01" min="0" name="service_charge_value" id="serviceChargeValue" class="mi-input" value="{{ old('service_charge_value', $isEdit ? $invoice->service_charge_value : 0) }}" {{ $financialsLocked ? 'readonly' : '' }}>
                    </div>
                    @error('service_charge_value')<div class="mi-error">{{ $message }}</div>@enderror
                </div>

                <div style="margin-bottom: 12px;">
                    <label class="mi-label">Delivery fee</label>
                    <input type="number" step="0.01" min="0" name="delivery_fee" id="deliveryFee" class="mi-input" value="{{ old('delivery_fee', $isEdit ? $invoice->delivery_fee : 0) }}" {{ $financialsLocked ? 'readonly' : '' }}>
                    @error('delivery_fee')<div class="mi-error">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label class="mi-label">Invoice discount</label>
                    <div style="display: flex; gap: 8px;">
                        <div class="mi-toggle" data-toggle="discount">
                            <button type="button" data-type="fixed" class="{{ old('discount_type', $isEdit ? $invoice->discount_type : 'fixed') === 'fixed' ? 'active' : '' }}">Fixed</button>
                            <button type="button" data-type="percentage" class="{{ old('discount_type', $isEdit ? $invoice->discount_type : 'fixed') === 'percentage' ? 'active' : '' }}">%</button>
                        </div>
                        <input type="hidden" name="discount_type" id="discountType" value="{{ old('discount_type', $isEdit ? $invoice->discount_type : 'fixed') }}">
                        <input type="number" step="0.01" min="0" name="discount_value" id="discountValue" class="mi-input" value="{{ old('discount_value', $isEdit ? $invoice->discount_value : 0) }}" {{ ($canOverride && ! $financialsLocked) ? '' : 'readonly' }}>
                    </div>
                    @error('discount_value')<div class="mi-error">{{ $message }}</div>@enderror
                    @unless($canOverride)
                        <div class="mi-help">Invoice discounts require edit permission.</div>
                    @endunless
                </div>
            </div>

            <div class="mi-card" style="position: sticky; top: 16px;">
                <h3>Summary</h3>
                <div class="mi-summary-line"><span>Subtotal</span><span id="sumSubtotal">₦0.00</span></div>
                <div class="mi-summary-line"><span id="sumServiceLabel">Service charge</span><span id="sumService">₦0.00</span></div>
                <div class="mi-summary-line"><span>Delivery fee</span><span id="sumDelivery">₦0.00</span></div>
                <div class="mi-summary-line"><span id="sumDiscountLabel">Discount</span><span id="sumDiscount">−₦0.00</span></div>
                <div class="mi-summary-line total"><span>Grand total</span><span id="sumGrand">₦0.00</span></div>

                <div class="mi-actions">
                    <a href="{{ $isEdit ? route('admin.manual-invoices.show', $invoice) : route('admin.manual-invoices.index') }}" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary" id="submitInvoice">{{ $submitLabel ?? ($isEdit ? 'Save Changes' : 'Generate Invoice') }}</button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    const productsUrl = @json(route('admin.manual-invoices.products'));
    const canOverride = @json((bool) $canOverride);
    const financialsLocked = @json((bool) $financialsLocked);
    const initialItems = @json($initialItems);
    // Old input is restored after a validation redirect so a failed submit never
    // silently drops the lines the user typed.
    const oldItems = @json(old('items', []));
    const money = (value) => '₦' + Number(value || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const state = { items: [] };
    const body = document.getElementById('itemsBody');
    const table = document.getElementById('itemsTable');
    const empty = document.getElementById('itemsEmpty');

    const el = (id) => document.getElementById(id);
    const round = (n) => Math.round((Number(n) + Number.EPSILON) * 100) / 100;

    const hasProductId = (value) => value !== null && value !== undefined && String(value).trim() !== '' && Number.isFinite(Number(value));

    function addItem(product, quantity = 1) {
        // Check if already exists (skip dedup for manual products without id)
        const existing = hasProductId(product.id) ? state.items.find((row) => Number(row.product_id) === Number(product.id)) : null;
        if (existing) {
            existing.quantity = Number(existing.quantity) + Number(quantity);
        } else {
            state.items.push({
                product_id: product.id ?? null,
                name: product.name,
                sku: product.sku || '',
                unit: product.unit || '',
                image: product.image || '',
                price: Number(product.price || 0),
                quantity: Number(quantity),
                discount_amount: 0,
                is_active: product.is_active !== false,
            });
        }
        render();
    }

    function render() {
        body.innerHTML = '';
        state.items.forEach((item, index) => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <img class="mi-thumb" src="${item.image || 'data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2240%22 height=%2240%22><rect width=%2240%22 height=%2240%22 fill=%22%23f1f5f9%22/></svg>'}" alt="">
                        <div>
                            <div class="mi-item-name">${escapeHtml(item.name)}</div>
                            <div class="mi-item-meta">${escapeHtml(item.sku || 'No SKU')}${item.unit ? ' · ' + escapeHtml(item.unit) : ''}</div>
                            <input type="hidden" name="items[${index}][product_id]" value="${item.product_id == null ? '' : escapeHtml(item.product_id)}">
                            ${item.product_id == null ? `<input type="hidden" name="items[${index}][product_name]" value="${escapeHtml(item.name)}">` : ''}
                            ${item.product_id == null && item.sku ? `<input type="hidden" name="items[${index}][product_sku]" value="${escapeHtml(item.sku)}">` : ''}
                            ${item.product_id == null && item.unit ? `<input type="hidden" name="items[${index}][unit]" value="${escapeHtml(item.unit)}">` : ''}
                        </div>
                    </div>
                </td>
                <td><input type="number" min="1" step="1" name="items[${index}][quantity]" class="mi-qty" data-index="${index}" data-field="quantity" value="${item.quantity}" ${financialsLocked ? 'disabled' : ''}></td>
                <td><input type="number" min="0" step="0.01" name="items[${index}][unit_price]" class="mi-price" data-index="${index}" data-field="price" value="${Number(item.price).toFixed(2)}" ${(canOverride && !financialsLocked) ? '' : 'readonly'}></td>
                <td><input type="number" min="0" step="0.01" name="items[${index}][discount_amount]" class="mi-discount" data-index="${index}" data-field="discount_amount" value="${Number(item.discount_amount).toFixed(2)}" ${(canOverride && !financialsLocked) ? '' : 'readonly'}></td>
                <td style="text-align:right;font-weight:600;" data-line-total="${index}">${money(lineTotal(item))}</td>
                <td>${financialsLocked ? '' : '<button type="button" class="mi-remove" data-remove="' + index + '" title="Remove">×</button>'}</td>
            `;
            body.appendChild(tr);
        });

        table.style.display = state.items.length ? 'table' : 'none';
        empty.style.display = state.items.length ? 'none' : 'block';
        recalc();
    }

    function lineTotal(item) {
        const gross = round(Number(item.price) * Number(item.quantity));
        const discount = Math.min(Number(item.discount_amount) || 0, gross);
        return round(gross - discount);
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function recalc() {
        const subtotal = round(state.items.reduce((sum, item) => sum + lineTotal(item), 0));
        const serviceType = el('serviceChargeType').value;
        const serviceValue = Number(el('serviceChargeValue').value || 0);
        const service = serviceType === 'percentage' ? round(subtotal * serviceValue / 100) : round(serviceValue);
        const delivery = round(Number(el('deliveryFee').value || 0));
        const discountType = el('discountType').value;
        const discountValue = Number(el('discountValue').value || 0);
        let discount = discountType === 'percentage' ? round(subtotal * discountValue / 100) : round(discountValue);
        discount = Math.min(discount, round(subtotal + service + delivery));
        const grand = round(subtotal + service + delivery - discount);

        el('sumSubtotal').textContent = money(subtotal);
        el('sumServiceLabel').textContent = serviceType === 'percentage' ? `Service charge (${serviceValue}%)` : 'Service charge';
        el('sumService').textContent = money(service);
        el('sumDelivery').textContent = money(delivery);
        el('sumDiscountLabel').textContent = discountType === 'percentage' ? `Discount (${discountValue}%)` : 'Discount';
        el('sumDiscount').textContent = '−' + money(discount);
        el('sumGrand').textContent = money(grand);

        state.items.forEach((item, index) => {
            const cell = document.querySelector('[data-line-total="' + index + '"]');
            if (cell) cell.textContent = money(lineTotal(item));
        });
    }

    body.addEventListener('input', (event) => {
        const input = event.target;
        if (!input.dataset || !input.dataset.field) return;
        const index = Number(input.dataset.index);
        const field = input.dataset.field;
        const item = state.items[index];
        if (!item) return;

        if (field === 'quantity') {
            item.quantity = Math.max(1, Math.floor(Number(input.value || 1)));
        } else {
            item[field] = Math.max(0, Number(input.value || 0));
        }
        recalc();
    });

    body.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove]');
        if (!button) return;
        state.items.splice(Number(button.dataset.remove), 1);
        render();
    });

    // Customer picker: prefill the invoice's contact snapshot.
    el('customerSelect').addEventListener('change', function () {
        const option = this.options[this.selectedIndex];
        el('customerId').value = this.value || '';
        if (!this.value) return;
        el('customerName').value = option.dataset.name || '';
        el('customerPhone').value = option.dataset.phone || '';
        el('customerEmail').value = option.dataset.email || '';
        el('deliveryAddress').value = option.dataset.address || '';
        el('deliveryCity').value = option.dataset.city || '';
        el('deliveryState').value = option.dataset.state || '';
    });

    // Fixed / percentage toggles.
    document.querySelectorAll('[data-toggle]').forEach((group) => {
        group.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-type]');
            if (!button) return;
            group.querySelectorAll('button').forEach((b) => b.classList.remove('active'));
            button.classList.add('active');
            if (group.dataset.toggle === 'service') {
                el('serviceChargeType').value = button.dataset.type;
            } else {
                el('discountType').value = button.dataset.type;
            }
            recalc();
        });
    });

    ['serviceChargeValue', 'deliveryFee', 'discountValue'].forEach((id) => {
        el(id).addEventListener('input', recalc);
    });

    // Catalogue search.
    const search = el('productSearch');
    const results = el('productResults');
    let timer = null;
    let lastResults = [];

    function showResults(products) {
        lastResults = products;
        if (!products.length) {
            results.innerHTML = '<div style="padding:14px;font-size:13px;color:#94a3b8;">No products match that search.</div>';
            results.classList.add('open');
            return;
        }
        results.innerHTML = products.map((product) => `
            <div class="mi-result" data-product-id="${product.id}">
                <img src="${product.image || ''}" alt="">
                <div style="flex:1;">
                    <div class="mi-result-name">${escapeHtml(product.name)}</div>
                    <div class="mi-result-meta">${escapeHtml(product.sku || 'No SKU')} · ${money(product.price)}${product.unit ? ' / ' + escapeHtml(product.unit) : ''}</div>
                </div>
                <div style="font-size:11px;color:${product.is_active ? '#059669' : '#b45309'};">${product.is_active ? 'Active' : 'Unavailable'}</div>
            </div>
        `).join('');
        results.classList.add('open');
    }

    function searchProducts(term) {
        fetch(productsUrl + '?q=' + encodeURIComponent(term), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((response) => response.json())
            .then((payload) => showResults(payload.products || []))
            .catch(() => showResults([]));
    }

    search.addEventListener('input', function () {
        clearTimeout(timer);
        const term = this.value.trim();
        timer = setTimeout(() => searchProducts(term), 220);
    });

    search.addEventListener('focus', function () {
        if (!lastResults.length) searchProducts(this.value.trim());
    });

    results.addEventListener('click', function (event) {
        const row = event.target.closest('[data-product-id]');
        if (!row) return;
        const product = lastResults.find((p) => String(p.id) === row.dataset.productId);
        if (!product) return;
        addItem(product);
        search.value = '';
        results.classList.remove('open');
        search.focus();
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.mi-search-wrap')) results.classList.remove('open');
    });

    // Manual product entry toggle.
    const manualEntry = el('manualProductEntry');
    const toggleManualBtn = el('toggleManualEntryBtn');
    const cancelManualBtn = el('cancelManualProductBtn');
    const addManualBtn = el('addManualProductBtn');

    toggleManualBtn.addEventListener('click', function () {
        const show = manualEntry.style.display === 'none';
        manualEntry.style.display = show ? 'grid' : 'none';
        if (show) el('manualProductName').focus();
    });

    cancelManualBtn.addEventListener('click', function () {
        manualEntry.style.display = 'none';
        ['manualProductName', 'manualProductSku', 'manualProductUnit', 'manualProductPrice'].forEach(id => el(id).value = '');
    });

    addManualBtn.addEventListener('click', function () {
        const name = el('manualProductName').value.trim();
        if (!name) {
            el('manualProductName').focus();
            return;
        }
        addItem({
            id: null,
            name: name,
            sku: el('manualProductSku').value.trim() || null,
            unit: el('manualProductUnit').value.trim() || null,
            image: null,
            price: Number(el('manualProductPrice').value || 0),
            is_active: true,
        }, 1);
        manualEntry.style.display = 'none';
        ['manualProductName', 'manualProductSku', 'manualProductUnit', 'manualProductPrice'].forEach(id => el(id).value = '');
    });

    // Prevent accidental duplicate submissions (the server also validates).
    el('manualInvoiceForm').addEventListener('submit', function () {
        const button = el('submitInvoice');
        button.disabled = true;
        button.textContent = 'Saving…';
    });

    const baseItems = (initialItems || []).map((item) => ({ ...item }));

    // Rebuild the line list from old input after a failed validation redirect.
    // Catalogue lines are matched against the invoice's saved items; a line with
    // no product_id is a manually typed product and keeps its own name.
    const restoredItems = (oldItems || []).map((row) => {
        const productId = hasProductId(row.product_id) ? Number(row.product_id) : null;
        const catalogueItem = productId === null ? null : baseItems.find((item) => hasProductId(item.product_id) && Number(item.product_id) === productId);

        return {
            product_id: productId,
            name: productId === null ? String(row.product_name || '').trim() : (catalogueItem ? catalogueItem.name : 'Catalogue product'),
            sku: productId === null ? (row.product_sku || '') : (catalogueItem ? catalogueItem.sku : ''),
            unit: productId === null ? (row.unit || '') : (catalogueItem ? catalogueItem.unit : ''),
            image: catalogueItem ? catalogueItem.image : '',
            price: Number(row.unit_price || 0),
            quantity: Math.max(1, Number(row.quantity || 1)),
            discount_amount: Number(row.discount_amount || 0),
            is_active: catalogueItem ? catalogueItem.is_active : true,
        };
    });

    state.items = restoredItems.length ? restoredItems : baseItems;
    render();
})();
</script>
