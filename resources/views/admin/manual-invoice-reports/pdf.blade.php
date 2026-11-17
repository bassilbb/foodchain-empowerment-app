<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Manual Invoice Report</title>
    <style>
        @page { margin: 24px 26px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0 0 4px; color: #0f172a; }
        .muted { color: #6b7280; }
        .meta { margin-bottom: 12px; font-size: 9px; }
        .stats { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .stats td { background: #f8fafc; border: 1px solid #e5e7eb; padding: 7px 9px; width: 25%; }
        .stats .label { font-size: 7px; text-transform: uppercase; letter-spacing: .6px; color: #94a3b8; }
        .stats .value { font-size: 11px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #0f172a; color: #fff; font-size: 7px; text-transform: uppercase; letter-spacing: .4px; padding: 6px; text-align: left; }
        table.data td { border-bottom: 1px solid #e5e7eb; padding: 5px 6px; font-size: 8px; }
        table.data tr.alt td { background: #f9fafb; }
        .right { text-align: right; }
        .section-title { font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: .6px; color: #334155; margin: 14px 0 6px; }
        .footer { position: fixed; bottom: 12px; left: 26px; right: 26px; border-top: 1px solid #e5e7eb; padding-top: 5px; font-size: 7px; color: #9ca3af; }
    </style>
</head>
<body>
    <h1>Manual Invoice Report</h1>
    <div class="meta muted">
        Period: {{ $filters['date_from'] }} to {{ $filters['date_to'] }} ·
        Generated {{ now()->format('d M Y H:i') }} ·
        Source: Manual Invoices only (marketplace orders excluded)
    </div>

    <table class="stats">
        <tr>
            <td><div class="label">Invoices</div><div class="value">{{ number_format($stats['count']) }}</div></td>
            <td><div class="label">Invoiced</div><div class="value">{{ format_currency($stats['invoiced']) }}</div></td>
            <td><div class="label">Collected</div><div class="value">{{ format_currency($stats['collected']) }}</div></td>
            <td><div class="label">Outstanding</div><div class="value">{{ format_currency($stats['outstanding']) }}</div></td>
        </tr>
        <tr>
            <td><div class="label">Service charges</div><div class="value">{{ format_currency($stats['service_charges']) }}</div></td>
            <td><div class="label">Delivery fees</div><div class="value">{{ format_currency($stats['delivery_fees']) }}</div></td>
            <td><div class="label">Discounts</div><div class="value">{{ format_currency($stats['discounts']) }}</div></td>
            <td><div class="label">Cancelled</div><div class="value">{{ number_format($stats['cancelled']) }}</div></td>
        </tr>
    </table>

    <div class="section-title">Invoice listing</div>
    <table class="data">
        <thead>
            <tr>
                <th>Invoice</th>
                <th>Date</th>
                <th>Due</th>
                <th>Customer</th>
                <th>Officer</th>
                <th class="right">Total</th>
                <th class="right">Paid</th>
                <th class="right">Outstanding</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $index => $row)
            <tr class="{{ $index % 2 === 1 ? 'alt' : '' }}">
                <td>{{ $row['invoice_number'] }}</td>
                <td>{{ $row['invoice_date'] }}</td>
                <td>{{ $row['due_date'] }}</td>
                <td>{{ $row['customer_name'] }}<br><span class="muted">{{ $row['customer_phone'] }}</span></td>
                <td>{{ $row['officer'] }}</td>
                <td class="right">{{ format_currency($row['grand_total']) }}</td>
                <td class="right">{{ format_currency($row['amount_paid']) }}</td>
                <td class="right">{{ format_currency($row['outstanding_balance']) }}</td>
                <td>{{ $row['payment_status'] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        {{ app_name() }} · Manual invoice report · {{ count($rows) }} row(s) · No marketplace orders are included.
    </div>
</body>
</html>
