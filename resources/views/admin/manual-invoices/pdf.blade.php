<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        @page { margin: 28px 32px 70px 32px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; margin: 0; }
        .muted { color: #6b7280; }
        .small { font-size: 9px; }
        .right { text-align: right; }
        .center { text-align: center; }
        .brand-table { width: 100%; border-collapse: collapse; }
        .brand-table td { vertical-align: top; }
        .logo { max-height: 54px; max-width: 170px; }
        .company-name { font-size: 19px; font-weight: bold; color: #064e3b; }
        .doc-title { font-size: 26px; font-weight: bold; letter-spacing: 2px; color: #0f172a; }
        .rule { border-top: 2px solid #0f172a; margin: 14px 0 16px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .meta-table td { width: 33.33%; vertical-align: top; padding-right: 10px; }
        .box { background: #f8fafc; border: 1px solid #e5e7eb; padding: 9px 11px; }
        .label { font-size: 8px; letter-spacing: 1px; text-transform: uppercase; color: #94a3b8; font-weight: bold; }
        .value { font-size: 11px; color: #0f172a; font-weight: bold; margin-top: 3px; }
        .items { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .items th { background: #0f172a; color: #ffffff; font-size: 8px; letter-spacing: .5px; text-transform: uppercase; padding: 7px 6px; text-align: left; }
        .items td { border-bottom: 1px solid #e5e7eb; padding: 7px 6px; vertical-align: top; }
        .items tr.alt td { background: #f9fafb; }
        .product-name { font-weight: bold; color: #0f172a; }
        .totals { width: 46%; margin-left: 54%; border-collapse: collapse; margin-top: 10px; }
        .totals td { padding: 5px 6px; font-size: 10px; color: #4b5563; }
        .totals td.amount { text-align: right; font-weight: bold; color: #0f172a; }
        .totals tr.grand td { border-top: 2px solid #0f172a; font-size: 14px; font-weight: bold; color: #0f172a; padding-top: 8px; }
        .totals tr.outstanding td { background: #fef3c7; font-weight: bold; color: #92400e; }
        .section { margin-top: 16px; }
        .section-title { font-size: 8px; letter-spacing: 1px; text-transform: uppercase; color: #64748b; font-weight: bold; margin-bottom: 5px; }
        .two-col { width: 100%; border-collapse: collapse; }
        .two-col td { vertical-align: top; width: 50%; padding-right: 14px; }
        .two-col td:last-child { padding-right: 0; padding-left: 14px; }
        .pay-instructions { font-size: 10px; line-height: 1.55; color: #374151; }
        .terms { font-size: 9px; line-height: 1.55; color: #4b5563; white-space: pre-line; }
        .signature-table { width: 100%; border-collapse: collapse; margin-top: 34px; table-layout: fixed; }
        .signature-table td { padding: 0; vertical-align: bottom; }
        .signature-table td.signature-cell { width: 46%; }
        .signature-table td.signature-spacer { width: 8%; }
        .signature-table tr.signature-content td { height: 56px; }
        .signature-table tr.signature-labels td { padding-top: 6px; font-size: 9px; color: #6b7280; }
        .signature-table tr.signature-rule td { height: 18px; }
        .signature-table tr.signature-rule td.signature-rule-line { border-top: 1px solid #9ca3af; }
        .signature-image { display: block; max-height: 50px; max-width: 170px; }
        .signature-date { display: block; font-size: 11px; font-weight: bold; color: #0f172a; }
        .footer { position: fixed; left: 32px; right: 32px; bottom: 18px; border-top: 1px solid #e5e7eb; padding-top: 6px; font-size: 8px; color: #9ca3af; }
        .badge { display: inline-block; padding: 3px 9px; border-radius: 10px; font-size: 9px; font-weight: bold; }
        .badge-paid { background: #dcfce7; color: #166534; }
        .badge-partial { background: #dbeafe; color: #1d4ed8; }
        .badge-overdue { background: #fef3c7; color: #92400e; }
        .badge-cancelled { background: #fee2e2; color: #991b1b; }
        .badge-unpaid { background: #e5e7eb; color: #374151; }
    </style>
</head>
<body>
    <table class="brand-table">
        <tr>
            <td style="width: 60%;">
                @if($logoData)
                    <img src="{{ $logoData }}" class="logo" alt="{{ $company['name'] }}">
                    <div class="company-name" style="font-size: 13px; margin-top: 4px;">{{ $company['name'] }}</div>
                @else
                    <div class="company-name">{{ $company['name'] }}</div>
                @endif
                <div class="muted small" style="margin-top: 6px; line-height: 1.55;">
                    {{ $company['address'] }}<br>
                    @if($company['phone'])Phone: {{ $company['phone'] }}<br>@endif
                    @if($company['email'])Email: {{ $company['email'] }}<br>@endif
                    @if($company['website'])Website: {{ $company['website'] }}<br>@endif
                    @if($company['rc_number'])RC: {{ $company['rc_number'] }}@endif
                </div>
            </td>
            <td style="width: 40%;" class="right">
                <div class="doc-title">INVOICE</div>
                <div style="font-size: 12px; font-weight: bold; margin-top: 3px;">{{ $invoice->invoice_number }}</div>
                <div style="margin-top: 7px;">
                    @php
                        $badge = match ($invoice->effective_status) {
                            'paid' => 'badge-paid',
                            'partial' => 'badge-partial',
                            'overdue' => 'badge-overdue',
                            'cancelled' => 'badge-cancelled',
                            default => 'badge-unpaid',
                        };
                    @endphp
                    <span class="badge {{ $badge }}">{{ strtoupper($invoice->status_label) }}</span>
                </div>
                <div class="muted small" style="margin-top: 7px;">Manual Invoice · Offline order</div>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table class="meta-table">
        <tr>
            <td>
                <div class="box">
                    <div class="label">Bill To</div>
                    <div class="value">{{ $invoice->customer_name }}</div>
                    <div class="small muted" style="margin-top: 3px;">
                        {{ $invoice->customer_phone }}
                        @if($invoice->customer_email)<br>{{ $invoice->customer_email }}@endif
                        @if($invoice->delivery_address)<br>{{ $invoice->delivery_address }}@endif
                        @if($invoice->delivery_city || $invoice->delivery_state)
                            <br>{{ collect([$invoice->delivery_city, $invoice->delivery_lga, $invoice->delivery_state])->filter()->implode(', ') }}
                        @endif
                    </div>
                </div>
            </td>
            <td>
                <div class="box">
                    <div class="label">Invoice Details</div>
                    <div class="small" style="margin-top: 4px;">
                        <strong>Invoice date:</strong> {{ optional($invoice->invoice_date)->format('d M Y') }}<br>
                        <strong>Due date:</strong> {{ optional($invoice->due_date)->format('d M Y') ?? 'On receipt' }}<br>
                        <strong>Prepared by:</strong> {{ $invoice->creator?->name ?? '—' }}
                    </div>
                </div>
            </td>
            <td>
                <div class="box">
                    <div class="label">Amount Due</div>
                    <div class="value" style="font-size: 15px;">{{ format_currency($invoice->outstanding_balance) }}</div>
                    <div class="small muted" style="margin-top: 3px;">
                        Invoice total {{ format_currency($invoice->grand_total) }}<br>
                        Paid to date {{ format_currency($invoice->amount_paid) }}
                    </div>
                </div>
            </td>
        </tr>
    </table>

    <div class="section-title">Order details</div>
    <table class="items">
        <thead>
            <tr>
                <th style="width: 34px;">#</th>
                <th>Product</th>
                <th style="width: 60px;">SKU</th>
                <th style="width: 45px;">Unit</th>
                <th style="width: 72px;" class="right">Unit price</th>
                <th style="width: 32px;" class="center">Qty</th>
                <th style="width: 62px;" class="right">Discount</th>
                <th style="width: 72px;" class="right">Line total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $index => $item)
            <tr class="{{ $index % 2 === 1 ? 'alt' : '' }}">
                <td>{{ $index + 1 }}</td>
                <td>
                    <span class="product-name">{{ $item->product_name }}</span>
                    @unless($item->is_active_product)
                        <span class="small muted"> (catalogue item now unavailable)</span>
                    @endunless
                </td>
                <td class="small">{{ $item->product_sku ?: '—' }}</td>
                <td class="small">{{ $item->unit ?: '—' }}</td>
                <td class="right">{{ format_currency($item->unit_price) }}</td>
                <td class="center">{{ $item->quantity }}</td>
                <td class="right">{{ format_currency($item->discount_amount) }}</td>
                <td class="right"><strong>{{ format_currency($item->line_total) }}</strong></td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="amount">{{ format_currency($invoice->subtotal) }}</td></tr>
        <tr><td>{{ $invoice->service_charge_label }}</td><td class="amount">{{ format_currency($invoice->service_charge_amount) }}</td></tr>
        <tr><td>Delivery fee</td><td class="amount">{{ format_currency($invoice->delivery_fee) }}</td></tr>
        <tr><td>{{ $invoice->discount_label }}</td><td class="amount">−{{ format_currency($invoice->discount_amount) }}</td></tr>
        <tr class="grand"><td>Grand total</td><td class="amount">{{ format_currency($invoice->grand_total) }}</td></tr>
        <tr><td>Amount paid</td><td class="amount">{{ format_currency($invoice->amount_paid) }}</td></tr>
        <tr class="outstanding"><td>Outstanding balance</td><td class="amount">{{ format_currency($invoice->outstanding_balance) }}</td></tr>
    </table>

    <table class="two-col" style="margin-top: 16px;">
        <tr>
            <td>
                <div class="section">
                    <div class="section-title">Payment instructions</div>
                    <div class="pay-instructions">
                        @forelse($banks ?? [] as $bank)
                            <strong>{{ $bank->bank_name }}</strong> — {{ $bank->account_number }}<br>
                            {{ $bank->account_name }}<br>
                            @if($bank->instructions)<span class="muted">{{ $bank->instructions }}</span><br>@endif
                        @empty
                            Please contact us for current bank transfer details.<br>
                        @endforelse
                        <span class="muted">Quote <strong>{{ $invoice->invoice_number }}</strong> as your payment reference.</span>
                    </div>
                </div>

                @if($invoice->notes)
                <div class="section">
                    <div class="section-title">Notes</div>
                    <div class="small" style="white-space: pre-line; color: #4b5563;">{{ $invoice->notes }}</div>
                </div>
                @endif
            </td>
            <td>
                <div class="section">
                    <div class="section-title">Terms &amp; conditions</div>
                    <div class="terms">{{ $invoice->terms }}</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- A dedicated spacer column keeps the two underlines separated without indenting
         either column. The rules print directly beneath the artwork/date, with the
         labels underneath them. --}}
    <table class="signature-table">
        <tr class="signature-content">
            <td class="signature-cell" valign="bottom">
                @if($signatureData)
                    <img src="{{ $signatureData }}" class="signature-image" alt="Authorised signature">
                @endif
            </td>
            <td class="signature-spacer"></td>
            <td class="signature-cell" valign="bottom">
                <div class="signature-date">{{ $signatureDate?->format('d M Y') }}</div>
            </td>
        </tr>
        <tr class="signature-rule">
            <td class="signature-cell signature-rule-line"></td>
            <td class="signature-spacer"></td>
            <td class="signature-cell signature-rule-line"></td>
        </tr>
        <tr class="signature-labels">
            <td class="signature-cell">Authorised signature</td>
            <td class="signature-spacer"></td>
            <td class="signature-cell">Date</td>
        </tr>
    </table>

    <div class="footer">
        {{ $company['name'] }} · {{ $invoice->invoice_number }} · Generated {{ now()->format('d M Y H:i') }} · This is a computer-generated invoice.
    </div>
</body>
</html>
