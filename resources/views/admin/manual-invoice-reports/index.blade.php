{{-- resources/views/admin/manual-invoice-reports/index.blade.php --}}
@extends('admin.layouts.app')

@section('title', 'Manual Invoice Reports')
@section('header', 'Manual Invoice Reports')
@section('subheader', 'Invoiced, collected and outstanding totals for offline sales')

@section('content')
@if(session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-error">{{ session('error') }}</div>
@endif

<div class="stats-grid" style="margin-bottom: 20px;">
    <div class="stat-card accent">
        <div class="stat-icon sky"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg></div>
        <p class="stat-label">Invoices</p>
        <p class="stat-value">{{ number_format($stats['count']) }}</p>
    </div>
    <div class="stat-card success-card">
        <div class="stat-icon emerald"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 10v1"></path></svg></div>
        <p class="stat-label">Invoiced</p>
        <p class="stat-value sm">{{ format_currency($stats['invoiced']) }}</p>
    </div>
    <div class="stat-card">
        <div class="stat-icon indigo"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h4m-4 4h8M5 6h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z"></path></svg></div>
        <p class="stat-label">Collected</p>
        <p class="stat-value sm">{{ format_currency($stats['collected']) }}</p>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon amber"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg></div>
        <p class="stat-label">Outstanding</p>
        <p class="stat-value sm">{{ format_currency($stats['outstanding']) }}</p>
    </div>
</div>

<div class="stats-grid" style="margin-bottom: 20px;">
    <div class="stat-card">
        <div class="stat-icon cyan"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"></path></svg></div>
        <p class="stat-label">Service Charges</p>
        <p class="stat-value sm">{{ format_currency($stats['service_charges']) }}</p>
    </div>
    <div class="stat-card">
        <div class="stat-icon purple"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a2 2 0 104 0m-4 0a2 2 0 114 0"></path></svg></div>
        <p class="stat-label">Delivery Fees</p>
        <p class="stat-value sm">{{ format_currency($stats['delivery_fees']) }}</p>
    </div>
    <div class="stat-card">
        <div class="stat-icon rose"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h10v10M7 17L17 7"></path></svg></div>
        <p class="stat-label">Discounts</p>
        <p class="stat-value sm">{{ format_currency($stats['discounts']) }}</p>
    </div>
    <div class="stat-card">
        <div class="stat-icon red"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg></div>
        <p class="stat-label">Cancelled</p>
        <p class="stat-value">{{ number_format($stats['cancelled']) }}</p>
    </div>
</div>

<div class="filter-card" style="margin-bottom: 20px;">
    <form method="GET" action="{{ route('admin.manual-invoice-reports.index') }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; align-items: end;">
        <div class="form-group" style="margin: 0;">
            <label class="form-label">From</label>
            <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="form-input">
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">To</label>
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="form-input">
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Officer</label>
            <select name="created_by" class="form-select">
                <option value="">All officers</option>
                @foreach($officers as $officer)
                    <option value="{{ $officer->id }}" {{ (string) $filters['created_by'] === (string) $officer->id ? 'selected' : '' }}>{{ $officer->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Customer</label>
            <select name="customer_id" class="form-select">
                <option value="">All customers</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}" {{ (string) $filters['customer_id'] === (string) $customer->id ? 'selected' : '' }}>{{ trim($customer->first_name.' '.$customer->last_name) }} — {{ $customer->phone }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
                <option value="">All</option>
                @foreach(['unpaid' => 'Unpaid', 'partial' => 'Partially Paid', 'paid' => 'Paid', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled'] as $value => $label)
                    <option value="{{ $value }}" {{ $filters['status'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Group by</label>
            <select name="group" class="form-select">
                @foreach(['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $value => $label)
                    <option value="{{ $value }}" {{ request('group', 'daily') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] }}" class="form-input" placeholder="Invoice number">
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <button type="submit" class="btn btn-primary btn-sm">Apply</button>
            <a href="{{ route('admin.manual-invoice-reports.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </form>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;border-top:1px solid #e2e8f0;padding-top:14px;">
        <span style="font-size:12px;color:#64748b;align-self:center;">Export:</span>
        <a class="btn btn-outline btn-sm" href="{{ route('admin.manual-invoice-reports.export', array_merge(['format' => 'csv'], request()->query())) }}">CSV</a>
        <a class="btn btn-outline btn-sm" href="{{ route('admin.manual-invoice-reports.export', array_merge(['format' => 'xlsx'], request()->query())) }}">Excel</a>
        <a class="btn btn-outline btn-sm" href="{{ route('admin.manual-invoice-reports.export', array_merge(['format' => 'pdf'], request()->query())) }}">PDF</a>
    </div>
</div>

<div class="page-card" style="margin-bottom: 20px;">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Period summary</h3>
            <p class="page-card-subtitle">Collected is counted by payment date; invoiced by invoice date — no double counting.</p>
        </div>
    </div>
    <div class="page-card-body" style="padding:0;overflow-x:auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Period</th>
                    <th>Invoices</th>
                    <th>Invoiced</th>
                    <th>Collected</th>
                    <th>Outstanding</th>
                    <th>Service charges</th>
                    <th>Delivery fees</th>
                </tr>
            </thead>
            <tbody>
                @forelse($groups as $group)
                <tr>
                    <td style="font-weight:600;">{{ $group['label'] }}</td>
                    <td>{{ number_format($group['count']) }}</td>
                    <td>{{ format_currency($group['invoiced']) }}</td>
                    <td>{{ format_currency($group['collected']) }}</td>
                    <td>{{ format_currency($group['outstanding']) }}</td>
                    <td>{{ format_currency($group['service_charges']) }}</td>
                    <td>{{ format_currency($group['delivery_fees']) }}</td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:20px;">No activity in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="page-card">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Invoice listing</h3>
            <p class="page-card-subtitle">{{ $listing->total() }} invoice(s) in range</p>
        </div>
    </div>
    <div class="page-card-body" style="padding:0;overflow-x:auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Officer</th>
                    <th>Total</th>
                    <th>Paid</th>
                    <th>Outstanding</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($listing as $invoice)
                <tr>
                    <td><a href="{{ route('admin.manual-invoices.show', $invoice) }}" style="font-weight:600;color:#0f766e;text-decoration:none;">{{ $invoice->invoice_number }}</a></td>
                    <td>{{ optional($invoice->invoice_date)->format('d M Y') }}</td>
                    <td>{{ $invoice->customer_name }}<div style="font-size:11px;color:#94a3b8;">{{ $invoice->customer_phone }}</div></td>
                    <td>{{ $invoice->creator?->name ?? '—' }}</td>
                    <td>{{ format_currency($invoice->grand_total) }}</td>
                    <td>{{ format_currency($invoice->amount_paid) }}</td>
                    <td>{{ format_currency($invoice->outstanding_balance) }}</td>
                    <td><span class="badge {{ $invoice->status_badge_class }}">{{ $invoice->status_label }}</span></td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;color:#94a3b8;padding:20px;">No invoices match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($listing->hasPages())
    <div style="padding:16px;">{{ $listing->links() }}</div>
    @endif
</div>
@endsection
