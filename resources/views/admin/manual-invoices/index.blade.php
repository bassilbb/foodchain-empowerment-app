{{-- resources/views/admin/manual-invoices/index.blade.php --}}
@extends('admin.layouts.app')

@section('title', 'Manual Invoices')
@section('header', 'Manual Invoices')
@section('subheader', 'Offline invoices for phone, WhatsApp, walk-in and email orders')

@section('content')
@if(session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-error">{{ session('error') }}</div>
@endif

<div class="stats-grid" style="margin-bottom: 20px;">
    <div class="stat-card accent">
        <div class="stat-icon sky">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
        </div>
        <p class="stat-label">Total Invoices</p>
        <p class="stat-value">{{ number_format($stats['total']) }}</p>
    </div>
    <div class="stat-card success-card">
        <div class="stat-icon emerald">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <p class="stat-label">Invoiced Value</p>
        <p class="stat-value sm">{{ format_currency($stats['value']) }}</p>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon amber">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <p class="stat-label">Outstanding</p>
        <p class="stat-value sm">{{ format_currency($stats['outstanding']) }}</p>
    </div>
    <div class="stat-card danger">
        <div class="stat-icon red">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.5 0L3.16 16.25A2 2 0 005 19z"></path></svg>
        </div>
        <p class="stat-label">Overdue</p>
        <p class="stat-value">{{ number_format($stats['overdue']) }}</p>
    </div>
</div>

<div class="stats-grid" style="margin-bottom: 20px;">
    <div class="stat-card">
        <div class="stat-icon emerald"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg></div>
        <p class="stat-label">Paid</p>
        <p class="stat-value">{{ number_format($stats['paid']) }}</p>
    </div>
    <div class="stat-card">
        <div class="stat-icon amber"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3"></path></svg></div>
        <p class="stat-label">Unpaid</p>
        <p class="stat-value">{{ number_format($stats['unpaid']) }}</p>
    </div>
    <div class="stat-card">
        <div class="stat-icon indigo"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4"></path></svg></div>
        <p class="stat-label">Partially Paid</p>
        <p class="stat-value">{{ number_format($stats['partial']) }}</p>
    </div>
    <div class="stat-card">
        <div class="stat-icon rose"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg></div>
        <p class="stat-label">Cancelled</p>
        <p class="stat-value">{{ number_format($stats['cancelled']) }}</p>
    </div>
</div>

<div class="filter-card" style="margin-bottom: 20px;">
    <form method="GET" action="{{ route('admin.manual-invoices.index') }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; align-items: end;">
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-input" placeholder="Invoice no, customer, phone">
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Payment Status</label>
            <select name="status" class="form-select">
                <option value="">All</option>
                @foreach(['unpaid' => 'Unpaid', 'partial' => 'Partially Paid', 'paid' => 'Paid', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled'] as $value => $label)
                    <option value="{{ $value }}" {{ ($filters['status'] ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Invoice Status</label>
            <select name="invoice_status" class="form-select">
                <option value="">All</option>
                <option value="issued" {{ ($filters['invoice_status'] ?? '') === 'issued' ? 'selected' : '' }}>Issued</option>
                <option value="cancelled" {{ ($filters['invoice_status'] ?? '') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">Officer</label>
            <select name="created_by" class="form-select">
                <option value="">All officers</option>
                @foreach($officers as $officer)
                    <option value="{{ $officer->id }}" {{ (string) ($filters['created_by'] ?? '') === (string) $officer->id ? 'selected' : '' }}>{{ $officer->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">From</label>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-input">
        </div>
        <div class="form-group" style="margin: 0;">
            <label class="form-label">To</label>
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-input">
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="{{ route('admin.manual-invoices.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </form>
</div>

<div class="page-card">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">All Manual Invoices</h3>
            <p class="page-card-subtitle">{{ $invoices->total() }} invoice(s) — marketplace orders are not included</p>
        </div>
        @if(admin_can('manual_invoice_create'))
        <a href="{{ route('admin.manual-invoices.create') }}" class="btn btn-primary">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            Create Invoice
        </a>
        @endif
    </div>
    <div class="page-card-body" style="padding: 0; overflow-x: auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Customer</th>
                    <th>Date / Due</th>
                    <th>Total</th>
                    <th>Paid</th>
                    <th>Outstanding</th>
                    <th>Status</th>
                    <th>Officer</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($invoices as $invoice)
                <tr>
                    <td>
                        <a href="{{ route('admin.manual-invoices.show', $invoice) }}" style="font-weight: 600; color: #0f766e; text-decoration: none;">{{ $invoice->invoice_number }}</a>
                        <div style="font-size: 11px; color: #94a3b8;">Manual Invoice</div>
                    </td>
                    <td>
                        <div style="font-weight: 500; color: #1e293b;">{{ $invoice->customer_name }}</div>
                        <div style="font-size: 12px; color: #64748b;">{{ $invoice->customer_phone }}</div>
                    </td>
                    <td>
                        <div>{{ optional($invoice->invoice_date)->format('d M Y') }}</div>
                        <div style="font-size: 12px; color: {{ $invoice->isOverdue() ? '#dc2626' : '#64748b' }};">Due {{ optional($invoice->due_date)->format('d M Y') ?? '—' }}</div>
                    </td>
                    <td style="font-weight: 600;">{{ format_currency($invoice->grand_total) }}</td>
                    <td>{{ format_currency($invoice->amount_paid) }}</td>
                    <td>{{ format_currency($invoice->outstanding_balance) }}</td>
                    <td><span class="badge {{ $invoice->status_badge_class }}">{{ $invoice->status_label }}</span></td>
                    <td style="font-size: 12px; color: #64748b;">{{ $invoice->creator?->name ?? '—' }}</td>
                    <td style="text-align: right; white-space: nowrap;">
                        <a href="{{ route('admin.manual-invoices.show', $invoice) }}" class="btn btn-outline btn-sm">View</a>
                        <a href="{{ route('admin.manual-invoices.pdf', $invoice) }}" class="btn btn-outline btn-sm">PDF</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9">
                        <div class="empty-state">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                            <p>No manual invoices match your filters yet.</p>
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($invoices->hasPages())
    <div style="padding: 16px;">{{ $invoices->links() }}</div>
    @endif
</div>
@endsection
