<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Invoice {{ $invoice->invoice_number }} — {{ app_name() }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ site_favicon() ?? '/favicon.svg' }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Inter', sans-serif; background: #f1f5f9; color: #0f172a; padding: 24px 14px 60px; }
        .wrap { max-width: 860px; margin: 0 auto; }
        .topbar { display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 16px; }
        .brand { display: flex; align-items: center; gap: 10px; }
        .brand img { max-height: 44px; max-width: 150px; }
        .brand-name { font-size: 17px; font-weight: 800; color: #064e3b; }
        .doc-brand { display: flex; align-items: flex-start; gap: 14px; }
        .doc-logo { max-height: 54px; max-width: 160px; }
        .company-name { font-size: 15px; font-weight: 800; color: #0f172a; }
        .company-contact { margin-top: 4px; }
        .btn { display: inline-flex; align-items: center; gap: 7px; background: #0f766e; color: #fff; border: none; border-radius: 10px; padding: 10px 16px; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .btn.ghost { background: #fff; color: #0f766e; border: 1px solid #99f6e4; }
        .doc { background: #fff; border-radius: 18px; padding: 30px; box-shadow: 0 20px 60px -30px rgba(15,23,42,.45); }
        .doc-head { display: flex; justify-content: space-between; gap: 20px; flex-wrap: wrap; border-bottom: 2px solid #0f172a; padding-bottom: 18px; margin-bottom: 18px; }
        .doc-title { font-size: 28px; font-weight: 800; letter-spacing: -.02em; margin: 0; }
        .muted { color: #64748b; font-size: 12px; line-height: 1.55; }
        .badge { display: inline-block; padding: 4px 11px; border-radius: 999px; font-size: 11px; font-weight: 700; }
        .badge-paid { background: #dcfce7; color: #166534; }
        .badge-partial { background: #dbeafe; color: #1d4ed8; }
        .badge-overdue { background: #fef3c7; color: #92400e; }
        .badge-cancelled { background: #fee2e2; color: #991b1b; }
        .badge-unpaid { background: #e5e7eb; color: #374151; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 20px; }
        .box { background: #f8fafc; border: 1px solid #eef2f6; border-radius: 12px; padding: 13px 15px; }
        .label { font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #94a3b8; font-weight: 700; }
        .value { font-size: 14px; font-weight: 700; margin-top: 4px; }
        .items { width: 100%; border-collapse: collapse; }
        .items th { font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: #64748b; text-align: left; padding: 9px 6px; border-bottom: 1px solid #e2e8f0; }
        .items td { padding: 9px 6px; border-bottom: 1px solid #f1f5f9; font-size: 13px; vertical-align: top; }
        .right { text-align: right; }
        .center { text-align: center; }
        .items img { width: 36px; height: 36px; border-radius: 7px; object-fit: cover; background: #f1f5f9; }
        .totals { width: 100%; max-width: 340px; margin-left: auto; border-collapse: collapse; margin-top: 12px; }
        .totals td { padding: 6px 0; font-size: 13px; color: #475569; }
        .totals td:last-child { text-align: right; font-weight: 600; color: #0f172a; }
        .totals tr.grand td { border-top: 2px solid #0f172a; padding-top: 12px; font-size: 18px; font-weight: 800; }
        .totals tr.outstanding td { background: #fef3c7; color: #92400e; font-weight: 700; padding-left: 8px; padding-right: 8px; }
        .section { margin-top: 24px; }
        .section h4 { font-size: 11px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; margin: 0 0 8px; }
        .section p, .section li { font-size: 13px; color: #475569; line-height: 1.6; }
        .sign { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px; margin-top: 44px; }
        .sign-cell { min-width: 0; }
        .sign-art { height: 56px; display: flex; align-items: flex-end; }
        .sign-art img { display: block; max-height: 52px; max-width: 180px; }
        .sign-art .signed-date { font-size: 14px; font-weight: 700; color: #0f172a; padding-bottom: 2px; }
        .sign-label { padding-top: 6px; font-size: 12px; color: #64748b; }
        .sign-rule { border-top: 1px solid #94a3b8; height: 18px; margin-top: 4px; }
        .foot { text-align: center; font-size: 11px; color: #94a3b8; margin-top: 18px; }
        @media (max-width: 640px) {
            .doc { padding: 20px 16px; }
            .doc-title { font-size: 22px; }
            .sign { grid-template-columns: 1fr; }
            .items th:nth-child(3), .items td:nth-child(3),
            .items th:nth-child(4), .items td:nth-child(4),
            .items th:nth-child(7), .items td:nth-child(7) { display: none; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="topbar">
        <div class="brand">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $company['name'] }}">
            @else
                <span class="brand-name">{{ $company['name'] }}</span>
            @endif
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn ghost" href="{{ URL::temporarySignedRoute('manual-invoices.public.pdf', now()->addDays(30), ['token' => $invoice->public_token]) }}">Download PDF</a>
        </div>
    </div>

    <div class="doc">
        <div class="doc-head">
            <div class="doc-brand">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" class="doc-logo" alt="{{ $company['name'] }}">
                @endif
                <div>
                    <div class="company-name">{{ $company['name'] }}</div>
                    <div class="muted company-contact">
                        {{ $company['address'] }}<br>
                        @if($company['phone'])Phone: {{ $company['phone'] }}<br>@endif
                        @if($company['email'])Email: {{ $company['email'] }}<br>@endif
                        @if($company['website'])Website: {{ $company['website'] }}@endif
                    </div>
                </div>
            </div>
            <div class="right">
                <h1 class="doc-title" style="margin-top:0;">INVOICE</h1>
                <div class="muted" style="font-weight:600;color:#0f172a;font-size:13px;">{{ $invoice->invoice_number }}</div>
                <div class="muted">Issued {{ optional($invoice->invoice_date)->format('d M Y') }} · Due {{ optional($invoice->due_date)->format('d M Y') ?? 'on receipt' }}</div>
                @php
                    $badge = match ($invoice->effective_status) {
                        'paid' => 'badge-paid',
                        'partial' => 'badge-partial',
                        'overdue' => 'badge-overdue',
                        'cancelled' => 'badge-cancelled',
                        default => 'badge-unpaid',
                    };
                @endphp
                <div style="margin-top:10px;"><span class="badge {{ $badge }}">{{ $invoice->status_label }}</span></div>
            </div>
        </div>

        <div class="grid">
            <div class="box">
                <div class="label">Billed to</div>
                <div class="value">{{ $invoice->customer_name }}</div>
                <div class="muted">
                    {{ $invoice->customer_phone }}
                    @if($invoice->customer_email)<br>{{ $invoice->customer_email }}@endif
                    @if($invoice->delivery_address)<br>{{ $invoice->delivery_address }}@endif
                    @if($invoice->delivery_city || $invoice->delivery_state)
                        <br>{{ collect([$invoice->delivery_city, $invoice->delivery_lga, $invoice->delivery_state])->filter()->implode(', ') }}
                    @endif
                </div>
            </div>
            <div class="box">
                <div class="label">Amount due</div>
                <div class="value" style="font-size:18px;">{{ format_currency($invoice->outstanding_balance) }}</div>
                <div class="muted">Total {{ format_currency($invoice->grand_total) }} · Paid {{ format_currency($invoice->amount_paid) }}</div>
            </div>
            <div class="box">
                <div class="label">Payment status</div>
                <div class="value">{{ $invoice->status_label }}</div>
                <div class="muted">{{ $invoice->isOverdue() ? 'Past the due date' : 'Thank you for your business' }}</div>
            </div>
        </div>

        <div style="overflow-x:auto;">
            <table class="items">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>SKU</th>
                        <th>Unit</th>
                        <th class="right">Unit price</th>
                        <th class="center">Qty</th>
                        <th class="right">Discount</th>
                        <th class="right">Line total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoice->items as $item)
                    <tr>
                        <td>
                            <div style="font-weight:600;">{{ $item->product_name }}</div>
                        </td>
                        <td class="muted">{{ $item->product_sku ?: '—' }}</td>
                        <td class="muted">{{ $item->unit ?: '—' }}</td>
                        <td class="right">{{ format_currency($item->unit_price) }}</td>
                        <td class="center">{{ $item->quantity }}</td>
                        <td class="right">{{ format_currency($item->discount_amount) }}</td>
                        <td class="right" style="font-weight:600;">{{ format_currency($item->line_total) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <table class="totals">
            <tr><td>Subtotal</td><td>{{ format_currency($invoice->subtotal) }}</td></tr>
            <tr><td>{{ $invoice->service_charge_label }}</td><td>{{ format_currency($invoice->service_charge_amount) }}</td></tr>
            <tr><td>Delivery fee</td><td>{{ format_currency($invoice->delivery_fee) }}</td></tr>
            <tr><td>{{ $invoice->discount_label }}</td><td>−{{ format_currency($invoice->discount_amount) }}</td></tr>
            <tr class="grand"><td>Grand total</td><td>{{ format_currency($invoice->grand_total) }}</td></tr>
            <tr><td>Amount paid</td><td>{{ format_currency($invoice->amount_paid) }}</td></tr>
            <tr class="outstanding"><td>Outstanding</td><td>{{ format_currency($invoice->outstanding_balance) }}</td></tr>
        </table>

        <div class="section">
            <h4>Payment instructions</h4>
            @forelse($banks as $bank)
                <p style="margin:0 0 6px;">
                    <strong>{{ $bank->bank_name }}</strong> — {{ $bank->account_number }}<br>
                    {{ $bank->account_name }}
                    @if($bank->instructions)<br><span class="muted">{{ $bank->instructions }}</span>@endif
                </p>
            @empty
                <p>Please contact us for current bank transfer details.</p>
            @endforelse
            <p class="muted">Quote <strong>{{ $invoice->invoice_number }}</strong> as your payment reference.</p>
        </div>

        @if($invoice->notes)
        <div class="section">
            <h4>Notes</h4>
            <p style="white-space:pre-line;">{{ $invoice->notes }}</p>
        </div>
        @endif

        @if($invoice->terms)
        <div class="section">
            <h4>Terms &amp; conditions</h4>
            <p style="white-space:pre-line;">{{ $invoice->terms }}</p>
        </div>
        @endif

        <div class="sign">
            <div class="sign-cell">
                <div class="sign-art">
                    @if($signatureData)
                        <img src="{{ $signatureData }}" alt="Authorised signature">
                    @endif
                </div>
                <div class="sign-rule"></div>
                <div class="sign-label">Authorised signature</div>
            </div>
            <div class="sign-cell">
                <div class="sign-art">
                    <span class="signed-date">{{ $signatureDate?->format('d M Y') }}</span>
                </div>
                <div class="sign-rule"></div>
                <div class="sign-label">Date</div>
            </div>
        </div>
    </div>

    <div class="foot">
        {{ $company['name'] }} · This secure invoice link expires 30 days after it was generated.
    </div>
</div>
</body>
</html>
