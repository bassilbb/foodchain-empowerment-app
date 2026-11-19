@extends('admin.layouts.app')

@section('title', 'Service Charge Revenue')
@section('page-title', 'Service Charge Revenue')
@section('header', 'Reports')
@section('subheader', 'Internal revenue from product-based marketplace service charges')

@section('content')
<style>
    .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; }
    .chart-box { min-height: 300px; }
</style>
@php
    $money = fn ($value) => '₦'.number_format((float) $value, 2);
    $presets = [
        'today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This Week',
        'last_week' => 'Last Week', 'month' => 'This Month', 'last_month' => 'Last Month',
        'year' => 'This Year', 'custom' => 'Custom Range',
    ];
@endphp

<div class="page-card">
    <h3 class="page-card-title">
        <div style="background: linear-gradient(135deg, #0ea5e9, #0369a1);">
            <svg style="width:18px;height:18px;color:#fff;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        Revenue Filters
    </h3>

    <form method="GET" action="{{ route('admin.reports.service-charge-revenue') }}" class="filter-grid">
        <div class="form-group">
            <label class="form-label">Period</label>
            <select name="preset" class="form-select">
                @foreach ($presets as $key => $label)
                    <option value="{{ $key }}" @selected($filters['preset'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">From</label>
            <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="form-input">
        </div>
        <div class="form-group">
            <label class="form-label">To</label>
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="form-input">
        </div>
        <div class="form-group">
            <label class="form-label">Product</label>
            <select name="product_id" class="form-select">
                <option value="">All products</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) $filters['product_id'] === (string) $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Category</label>
            <select name="category_id" class="form-select">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Customer</label>
            <select name="user_id" class="form-select">
                <option value="">All customers</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}" @selected((string) $filters['user_id'] === (string) $customer->id)>{{ $customer->full_name }} ({{ $customer->email }})</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Order Number</label>
            <input type="text" name="order_number" value="{{ $filters['order_number'] }}" class="form-input" placeholder="FC-...">
        </div>
        <div class="form-group">
            <label class="form-label">Applied Rate</label>
            <select name="rate" class="form-select">
                <option value="">All rates</option>
                <option value="5" @selected((string) $filters['rate'] === '5')>5%</option>
                <option value="3" @selected((string) $filters['rate'] === '3')>3%</option>
                <option value="0" @selected((string) $filters['rate'] === '0')>0%</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Payment Status</label>
            <select name="payment_status" class="form-select">
                <option value="">All payment statuses</option>
                @foreach (['paid', 'partially_paid', 'pending', 'unpaid', 'refunded'] as $status)
                    <option value="{{ $status }}" @selected($filters['payment_status'] === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] }}" class="form-input" placeholder="Product or order no.">
        </div>
        <div class="form-group" style="display:flex;align-items:flex-end;gap:8px;">
            <button type="submit" class="btn-primary">Apply Filters</button>
            <a href="{{ route('admin.reports.service-charge-revenue') }}" class="btn-secondary">Reset</a>
        </div>
    </form>
</div>

<div class="stats-grid">
    <div class="stat-card"><p class="stat-label">Net Service Charge Revenue</p><p class="stat-value">{{ $money($stats['net']) }}</p></div>
    <div class="stat-card"><p class="stat-label">Gross Service Charge Revenue</p><p class="stat-value">{{ $money($stats['gross']) }}</p></div>
    <div class="stat-card"><p class="stat-label">Refunds &amp; Reversals</p><p class="stat-value">{{ $money($stats['refunds']) }}</p></div>
    <div class="stat-card"><p class="stat-label">Today</p><p class="stat-value sm">{{ $money($stats['today']) }}</p></div>
    <div class="stat-card"><p class="stat-label">This Week</p><p class="stat-value sm">{{ $money($stats['week']) }}</p></div>
    <div class="stat-card"><p class="stat-label">This Month</p><p class="stat-value sm">{{ $money($stats['month']) }}</p></div>
    <div class="stat-card"><p class="stat-label">Orders Generating Charges</p><p class="stat-value sm">{{ number_format($stats['orders']) }}</p></div>
    <div class="stat-card"><p class="stat-label">Products Sold with Charges</p><p class="stat-value sm">{{ number_format($stats['products_sold']) }}</p></div>
    @foreach ($stats['rate_bands'] as $band)
        <div class="stat-card"><p class="stat-label">Revenue from {{ $band['label'] }} Products</p><p class="stat-value sm">{{ $money($band['gross']) }}</p></div>
    @endforeach
</div>

<div class="grid-2">
    <div class="chart-box"><h3>Daily Trend</h3><canvas id="scDailyChart" height="110"></canvas></div>
    <div class="chart-box"><h3>Weekly Trend</h3><canvas id="scWeeklyChart" height="110"></canvas></div>
    <div class="chart-box"><h3>Monthly Trend</h3><canvas id="scMonthlyChart" height="110"></canvas></div>
    <div class="chart-box"><h3>Orders Generating Charges</h3><canvas id="scOrdersChart" height="110"></canvas></div>
</div>

<div class="grid-2">
    <div class="chart-box">
        <h3>Service Charge Rate Bands</h3>
        <canvas id="scRateChart" height="140"></canvas>
    </div>
    <div class="page-card">
        <h3 class="page-card-title">Top Products by Net Service Charge</h3>
        @if (empty($stats['top_products']))
            <p class="empty-state">No recognised service charge revenue in this period.</p>
        @else
            <table class="data-table">
                <thead><tr><th>Product</th><th>Qty</th><th>Net Revenue</th></tr></thead>
                <tbody>
                    @foreach ($stats['top_products'] as $product)
                        <tr>
                            <td>{{ $product['name'] }}</td>
                            <td>{{ number_format($product['quantity']) }}</td>
                            <td>{{ $money($product['net']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

<div class="page-card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <h3 class="page-card-title" style="margin:0;">Detailed Service Charge Report</h3>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            @foreach (['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $label)
                <a class="btn-secondary" href="{{ route('admin.reports.service-charge-revenue.export', array_merge(['format' => $format], request()->query())) }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @php
        $sortLink = fn (string $column, string $label) => '<a href="'.request()->fullUrlWithQuery([
            'sort_by' => $column,
            'sort_order' => $filters['sort_by'] === $column && $filters['sort_order'] === 'asc' ? 'desc' : 'asc',
        ]).'">'.$label.($filters['sort_by'] === $column ? ($filters['sort_order'] === 'asc' ? ' ↑' : ' ↓') : '').'</a>';
    @endphp

    <div style="overflow-x:auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>{!! $sortLink('transaction_date', 'Date') !!}</th>
                    <th>{!! $sortLink('order_number', 'Order No.') !!}</th>
                    <th>{!! $sortLink('product_name', 'Product') !!}</th>
                    <th>{!! $sortLink('quantity', 'Qty') !!}</th>
                    <th>{!! $sortLink('original_unit_price', 'Original Price') !!}</th>
                    <th>{!! $sortLink('rate_percent', 'Rate') !!}</th>
                    <th>{!! $sortLink('total_service_charge', 'Service Charge') !!}</th>
                    <th>Refunded</th>
                    <th>Net</th>
                    <th>{!! $sortLink('order_status', 'Order Status') !!}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($table as $row)
                    <tr>
                        <td>{{ optional($row->transaction_date)->format('Y-m-d H:i') }}</td>
                        <td>{{ $row->order_number }}</td>
                        <td>{{ $row->product_name }}</td>
                        <td>{{ $row->quantity }}</td>
                        <td>{{ $money($row->original_unit_price) }}</td>
                        <td>{{ number_format((float) $row->rate_percent, 0) }}%</td>
                        <td>{{ $money($row->total_service_charge) }}</td>
                        <td>{{ $money($row->refunded_amount) }}</td>
                        <td>{{ $money((float) $row->total_service_charge - (float) $row->refunded_amount) }}</td>
                        <td><span class="badge">{{ ucwords(str_replace('_', ' ', $row->order_status)) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="empty-state">No service charge transactions match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($table->hasPages())
        <div class="pagination">{{ $table->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
    const line = (id, data, label) => {
        const el = document.getElementById(id);
        if (!el || !data.length) return;
        new Chart(el, {
            type: 'line',
            data: {
                labels: data.map(d => d.label),
                datasets: [{
                    label: label,
                    data: data.map(d => d.revenue ?? d.orders ?? 0),
                    borderColor: '#0ea5e9',
                    backgroundColor: 'rgba(14,165,233,0.12)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 2,
                }],
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
        });
    };

    line('scDailyChart', @json($stats['daily']), 'Net revenue');
    line('scWeeklyChart', @json($stats['weekly']), 'Net revenue');
    line('scMonthlyChart', @json($stats['monthly']), 'Net revenue');

    const orders = @json($stats['orders_series']);
    const ordersEl = document.getElementById('scOrdersChart');
    if (ordersEl && orders.length) {
        new Chart(ordersEl, {
            type: 'bar',
            data: { labels: orders.map(d => d.label), datasets: [{ label: 'Orders', data: orders.map(d => d.orders), backgroundColor: '#14b8a6' }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }

    const rateEl = document.getElementById('scRateChart');
    if (rateEl) {
        new Chart(rateEl, {
            type: 'doughnut',
            data: {
                labels: @json(collect($stats['rate_bands'])->map(fn ($band) => $band['label'].' products')->all()),
                datasets: [{ data: @json(collect($stats['rate_bands'])->pluck('net')->all()), backgroundColor: ['#0ea5e9', '#f59e0b'] }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }
})();
</script>
@endpush
