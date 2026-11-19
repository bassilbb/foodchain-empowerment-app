<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Service Charge Revenue Report</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2937; margin: 28px; }
        h1 { font-size: 18px; margin: 0 0 4px; color: #0f172a; }
        h2 { font-size: 12px; margin: 20px 0 8px; color: #0f172a; }
        .meta { color: #6b7280; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e5e7eb; padding: 6px 7px; text-align: left; }
        th { background: #f1f5f9; font-size: 9px; text-transform: uppercase; color: #475569; }
        td.num, th.num { text-align: right; }
        .summary td { border: none; padding: 5px 0; }
        .summary .label { color: #6b7280; }
        .summary .value { font-weight: bold; text-align: right; }
        footer { margin-top: 24px; color: #9ca3af; font-size: 8px; }
    </style>
</head>
<body>
    <h1>Service Charge Revenue Report</h1>
    <p class="meta">
        Period: {{ $filters['date_from'] }} to {{ $filters['date_to'] }}
        @if ($filters['order_number']) &nbsp;|&nbsp; Order: {{ $filters['order_number'] }} @endif
        @if ($filters['rate']) &nbsp;|&nbsp; Rate: {{ $filters['rate'] }}% @endif
        @if ($filters['payment_status']) &nbsp;|&nbsp; Payment: {{ $filters['payment_status'] }} @endif
    </p>

    <table class="summary">
        <tr><td class="label">Net service charge revenue</td><td class="value">₦{{ number_format($stats['net'], 2) }}</td></tr>
        <tr><td class="label">Gross service charge revenue</td><td class="value">₦{{ number_format($stats['gross'], 2) }}</td></tr>
        <tr><td class="label">Refunds and reversals</td><td class="value">₦{{ number_format($stats['refunds'], 2) }}</td></tr>
        <tr><td class="label">Orders generating charges</td><td class="value">{{ number_format($stats['orders']) }}</td></tr>
        <tr><td class="label">Revenue from 5% products</td><td class="value">₦{{ number_format($stats['rate_5'], 2) }}</td></tr>
        <tr><td class="label">Revenue from 3% products</td><td class="value">₦{{ number_format($stats['rate_3'], 2) }}</td></tr>
    </table>

    <h2>Transactions</h2>
    <table>
        <thead>
            <tr>
                @foreach (array_keys($rows[0] ?? []) as $heading)
                    <th class="{{ in_array($heading, ['Quantity', 'Original Price', 'Rate', 'Service Charge Revenue', 'Refunded', 'Net Revenue'], true) ? 'num' : '' }}">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $value)
                        <td class="{{ in_array(array_search($value, $row, true), [3, 4, 5, 6, 7, 8], true) ? 'num' : '' }}">{{ $value }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="11">No service charge transactions match these filters.</td></tr>
            @endforelse
        </tbody>
    </table>

    <footer>Generated {{ now()->format('Y-m-d H:i') }} — internal financial report.</footer>
</body>
</html>
