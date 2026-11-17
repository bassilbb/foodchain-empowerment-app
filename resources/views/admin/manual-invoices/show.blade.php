{{-- resources/views/admin/manual-invoices/show.blade.php --}}
@extends('admin.layouts.app')

@section('title', 'Invoice '.$manualInvoice->invoice_number)
@section('header', 'Invoice '.$manualInvoice->invoice_number)
@section('subheader', 'Manual invoice for offline orders — not linked to marketplace checkout')

@section('content')
@if(session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-error">{{ session('error') }}</div>
@endif
@if(session('invoice_link'))
<div class="alert alert-info" style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;">
    <span>Secure customer link (expires in 30 days): <a href="{{ session('invoice_link') }}" target="_blank" rel="noopener" style="word-break:break-all;">{{ session('invoice_link') }}</a></span>
    <button type="button" class="btn btn-secondary btn-sm" onclick="navigator.clipboard.writeText('{{ session('invoice_link') }}')">Copy link</button>
</div>
@endif

<style>
    .mi-doc { background:#fff; border:1px solid #e2e8f0; border-radius:18px; padding:28px; box-shadow:0 12px 40px -24px rgba(15,23,42,.3); }
    .mi-doc-head { display:flex; justify-content:space-between; gap:24px; flex-wrap:wrap; border-bottom:2px solid #0f172a; padding-bottom:18px; margin-bottom:18px; }
    .mi-brand { display:flex; align-items:flex-start; gap:14px; margin-bottom:18px; }
    .mi-logo { max-height:54px; max-width:160px; }
    .mi-company-name { font-size:15px; font-weight:800; color:#0f172a; }
    .mi-company-contact { font-size:12px; color:#64748b; line-height:1.55; margin-top:4px; }
    .mi-doc-title { font-size:26px; font-weight:800; letter-spacing:-.02em; color:#0f172a; margin:0; }
    .mi-doc-sub { font-size:13px; color:#64748b; margin-top:4px; }
    .mi-meta { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:14px; margin-bottom:18px; }
    .mi-meta-box { background:#f8fafc; border:1px solid #eef2f6; border-radius:12px; padding:12px 14px; }
    .mi-meta-label { font-size:10px; text-transform:uppercase; letter-spacing:.08em; color:#94a3b8; font-weight:700; }
    .mi-meta-value { font-size:14px; color:#0f172a; font-weight:600; margin-top:4px; }
    .mi-two-col { display:grid; grid-template-columns:1.4fr 1fr; gap:24px; }
    .mi-items-table { width:100%; border-collapse:collapse; }
    .mi-items-table th { font-size:10px; text-transform:uppercase; letter-spacing:.06em; color:#64748b; text-align:left; padding:10px 8px; border-bottom:1px solid #e2e8f0; }
    .mi-items-table td { padding:10px 8px; border-bottom:1px solid #f1f5f9; font-size:13px; vertical-align:top; }
    .mi-summary { width:100%; }
    .mi-summary tr td { padding:7px 0; font-size:13px; color:#475569; }
    .mi-summary tr td:last-child { text-align:right; font-weight:600; color:#0f172a; }
    .mi-summary tr.grand td { border-top:2px solid #0f172a; padding-top:12px; font-size:18px; font-weight:800; }
    .mi-block { margin-top:22px; }
    .mi-block h4 { font-size:12px; text-transform:uppercase; letter-spacing:.08em; color:#64748b; margin:0 0 8px; }
    .mi-block p, .mi-block li { font-size:13px; color:#475569; line-height:1.6; }
    .mi-sign { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:24px; margin-top:40px; }
    .mi-sign-cell { min-width:0; }
    .mi-sign-art { height:56px; display:flex; align-items:flex-end; }
    .mi-sign-art img { display:block; max-height:52px; max-width:180px; }
    .mi-signed-date { font-size:13px; font-weight:700; color:#0f172a; padding-bottom:2px; }
    .mi-sign-label { padding-top:6px; font-size:12px; color:#64748b; }
    .mi-sign-rule { border-top:1px solid #94a3b8; height:18px; margin-top:4px; }
    .mi-action-bar { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:18px; }
    .mi-pay-table { width:100%; border-collapse:collapse; }
    .mi-pay-table th { font-size:10px; text-transform:uppercase; letter-spacing:.06em; color:#64748b; text-align:left; padding:8px; border-bottom:1px solid #e2e8f0; }
    .mi-pay-table td { padding:8px; border-bottom:1px solid #f1f5f9; font-size:13px; }
    .mi-log { list-style:none; margin:0; padding:0; }
    .mi-log li { padding:10px 0; border-bottom:1px solid #f1f5f9; font-size:13px; color:#475569; }
    .mi-log time { display:block; font-size:11px; color:#94a3b8; }
    @media (max-width: 980px) { .mi-two-col { grid-template-columns:1fr; } .mi-sign { grid-template-columns:1fr; } }
</style>

<div class="mi-action-bar">
    <a href="{{ route('admin.manual-invoices.index') }}" class="btn btn-secondary btn-sm">← All invoices</a>
    @if(admin_can('manual_invoice_edit') && $manualInvoice->is_editable)
        <a href="{{ route('admin.manual-invoices.edit', $manualInvoice) }}" class="btn btn-primary btn-sm">Edit</a>
    @endif
    <a href="{{ route('admin.manual-invoices.pdf', $manualInvoice) }}" class="btn btn-outline btn-sm">Download PDF</a>
    <a href="{{ route('admin.manual-invoices.print', $manualInvoice) }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Print</a>
    @if(admin_can('manual_invoice_send') && ! $manualInvoice->isCancelled())
        <button type="button" class="btn btn-outline btn-sm" onclick="openModal('sendModal')">Send</button>
    @endif
    @if(admin_can('manual_invoice_record_payment') && ! $manualInvoice->isCancelled() && (float) $manualInvoice->outstanding_balance > 0)
        <button type="button" class="btn btn-primary btn-sm" onclick="openModal('paymentModal')">Record Payment</button>
    @endif
    @if(admin_can('manual_invoice_create'))
        <form method="POST" action="{{ route('admin.manual-invoices.duplicate', $manualInvoice) }}" style="display:inline;" onsubmit="return confirm('Duplicate this invoice? A new invoice number will be issued and payment history will not be copied.');">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Duplicate</button>
        </form>
    @endif
    @if(admin_can('manual_invoice_cancel') && ! $manualInvoice->isCancelled() && (float) $manualInvoice->amount_paid <= 0)
        <button type="button" class="btn btn-warning btn-sm" onclick="openModal('cancelModal')">Cancel Invoice</button>
    @endif
    @if(admin_can('manual_invoice_delete') && ! $manualInvoice->isCancelled() && (float) $manualInvoice->amount_paid <= 0 && $manualInvoice->payments->isEmpty())
        <form method="POST" action="{{ route('admin.manual-invoices.destroy', $manualInvoice) }}" style="display:inline;" onsubmit="return confirm('Delete this invoice permanently? This is only allowed before any payment is recorded.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
        </form>
    @endif
</div>

<div class="mi-doc">
    <div class="mi-doc-head">
        <div>
            <div class="mi-brand">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" class="mi-logo" alt="{{ $company['name'] }}">
                @endif
                <div>
                    <div class="mi-company-name">{{ $company['name'] }}</div>
                    <div class="mi-company-contact">
                        {{ $company['address'] }}<br>
                        @if($company['phone'])Phone: {{ $company['phone'] }}<br>@endif
                        @if($company['email'])Email: {{ $company['email'] }}<br>@endif
                        @if($company['website'])Website: {{ $company['website'] }}@endif
                    </div>
                </div>
            </div>
            <h2 class="mi-doc-title">INVOICE</h2>
            <div class="mi-doc-sub">{{ $manualInvoice->invoice_number }}</div>
            <div class="mi-doc-sub" style="margin-top:8px;">Order source: <strong>Manual Invoice</strong> · {{ $manualInvoice->creator?->name ?? '—' }}</div>
        </div>
        <div style="text-align:right;">
            <div class="mi-doc-sub">Issued {{ optional($manualInvoice->invoice_date)->format('d M Y') }}</div>
            <div class="mi-doc-sub">Due {{ optional($manualInvoice->due_date)->format('d M Y') ?? '—' }}</div>
            <div style="margin-top:8px;"><span class="badge {{ $manualInvoice->status_badge_class }}">{{ $manualInvoice->status_label }}</span></div>
        </div>
    </div>

    <div class="mi-meta">
        <div class="mi-meta-box">
            <div class="mi-meta-label">Bill To</div>
            <div class="mi-meta-value">{{ $manualInvoice->customer_name }}</div>
            <div style="font-size:12px;color:#64748b;">{{ $manualInvoice->customer_phone }}@if($manualInvoice->customer_email) · {{ $manualInvoice->customer_email }}@endif</div>
            @if($manualInvoice->delivery_address)
                <div style="font-size:12px;color:#64748b;margin-top:4px;">{{ $manualInvoice->delivery_address }}@if($manualInvoice->delivery_city), {{ $manualInvoice->delivery_city }}@endif @if($manualInvoice->delivery_state), {{ $manualInvoice->delivery_state }}@endif</div>
            @endif
        </div>
        <div class="mi-meta-box">
            <div class="mi-meta-label">Invoice Total</div>
            <div class="mi-meta-value" style="font-size:18px;">{{ format_currency($manualInvoice->grand_total) }}</div>
            <div style="font-size:12px;color:#64748b;">Paid {{ format_currency($manualInvoice->amount_paid) }} · Outstanding {{ format_currency($manualInvoice->outstanding_balance) }}</div>
        </div>
        <div class="mi-meta-box">
            <div class="mi-meta-label">Prepared By</div>
            <div class="mi-meta-value">{{ $manualInvoice->creator?->name ?? '—' }}</div>
            <div style="font-size:12px;color:#64748b;">Created {{ $manualInvoice->created_at?->format('d M Y H:i') }}</div>
        </div>
    </div>

    <div class="mi-two-col">
        <div>
            <h4 style="font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#64748b;margin:0 0 8px;">Order details</h4>
            <div style="overflow-x:auto;">
                <table class="mi-items-table">
                    <thead>
                        <tr>
                            <th style="width:44px;">Image</th>
                            <th>Product</th>
                            <th>Unit</th>
                            <th style="text-align:right;">Unit price</th>
                            <th style="text-align:center;">Qty</th>
                            <th style="text-align:right;">Discount</th>
                            <th style="text-align:right;">Line total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($manualInvoice->items as $item)
                        <tr>
                            <td>
                                @if($item->product_image)
                                    <img src="{{ $item->product_image }}" alt="" style="width:36px;height:36px;border-radius:6px;object-fit:cover;background:#f1f5f9;">
                                @else
                                    <div style="width:36px;height:36px;border-radius:6px;background:#f1f5f9;"></div>
                                @endif
                            </td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">{{ $item->product_name }}</div>
                                <div style="font-size:11px;color:#94a3b8;">{{ $item->product_sku ?: 'No SKU' }}</div>
                                @unless($item->is_active_product)
                                    <div style="font-size:10px;color:#b45309;">Catalogue item now unavailable</div>
                                @endunless
                            </td>
                            <td>{{ $item->unit ?: '—' }}</td>
                            <td style="text-align:right;">{{ format_currency($item->unit_price) }}</td>
                            <td style="text-align:center;">{{ $item->quantity }}</td>
                            <td style="text-align:right;">{{ format_currency($item->discount_amount) }}</td>
                            <td style="text-align:right;font-weight:600;">{{ format_currency($item->line_total) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($manualInvoice->notes)
            <div class="mi-block">
                <h4>Notes</h4>
                <p style="white-space:pre-line;">{{ $manualInvoice->notes }}</p>
            </div>
            @endif

            @if($manualInvoice->customer_notes)
            <div class="mi-block">
                <h4>Customer notes</h4>
                <p style="white-space:pre-line;">{{ $manualInvoice->customer_notes }}</p>
            </div>
            @endif
        </div>

        <div>
            <h4 style="font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#64748b;margin:0 0 8px;">Payment summary</h4>
            <table class="mi-summary">
                <tr><td>Subtotal</td><td>{{ format_currency($manualInvoice->subtotal) }}</td></tr>
                <tr><td>{{ $manualInvoice->service_charge_label }}</td><td>{{ format_currency($manualInvoice->service_charge_amount) }}</td></tr>
                <tr><td>Delivery fee</td><td>{{ format_currency($manualInvoice->delivery_fee) }}</td></tr>
                <tr><td>{{ $manualInvoice->discount_label }}</td><td>−{{ format_currency($manualInvoice->discount_amount) }}</td></tr>
                <tr class="grand"><td>Grand total</td><td>{{ format_currency($manualInvoice->grand_total) }}</td></tr>
                <tr><td>Amount paid</td><td>{{ format_currency($manualInvoice->amount_paid) }}</td></tr>
                <tr><td><strong>Outstanding</strong></td><td>{{ format_currency($manualInvoice->outstanding_balance) }}</td></tr>
            </table>

            @if($manualInvoice->isOverdue())
            <div class="alert alert-warning" style="margin-top:12px;">This invoice is past its due date.</div>
            @endif

            @if($manualInvoice->terms)
            <div class="mi-block">
                <h4>Terms &amp; conditions</h4>
                <p style="white-space:pre-line;">{{ $manualInvoice->terms }}</p>
            </div>
            @endif
        </div>
    </div>

    <div class="mi-sign">
        <div class="mi-sign-cell">
            <div class="mi-sign-art">
                @if($signatureData)
                    <img src="{{ $signatureData }}" alt="Authorised signature">
                @endif
            </div>
            <div class="mi-sign-label">Authorised signature</div>
            <div class="mi-sign-rule"></div>
        </div>
        <div class="mi-sign-cell">
            <div class="mi-sign-art">
                <span class="mi-signed-date">{{ $signatureDate?->format('d M Y') }}</span>
            </div>
            <div class="mi-sign-label">Date</div>
            <div class="mi-sign-rule"></div>
        </div>
    </div>
</div>

@if($manualInvoice->isCancelled())
<div class="page-card" style="margin-top:20px;border-color:#fecaca;">
    <div class="page-card-body">
        <h3 class="page-card-title" style="color:#b91c1c;">Cancelled invoice</h3>
        <p class="page-card-subtitle">
            Cancelled {{ $manualInvoice->cancelled_at?->format('d M Y H:i') }} by {{ $manualInvoice->canceller?->name ?? '—' }}.
            Reason: {{ $manualInvoice->cancellation_reason ?: 'Not provided' }}.
            The record is retained for audit purposes.
        </p>
    </div>
</div>
@endif

<div class="page-card" style="margin-top:20px;">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Payment history</h3>
            <p class="page-card-subtitle">All payments recorded against this invoice</p>
        </div>
    </div>
    <div class="page-card-body" style="padding:0;overflow-x:auto;">
        <table class="mi-pay-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th>Recorded by</th>
                    <th>Status</th>
                    <th style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($manualInvoice->payments as $payment)
                <tr style="{{ $payment->isReversed() ? 'opacity:.55;' : '' }}">
                    <td>{{ optional($payment->payment_date)->format('d M Y') }}</td>
                    <td style="font-weight:600;">{{ format_currency($payment->amount) }}</td>
                    <td>{{ $payment->method_label }}</td>
                    <td>{{ $payment->payment_reference ?: '—' }}</td>
                    <td>{{ $payment->recorder?->name ?? '—' }}</td>
                    <td>
                        @if($payment->isReversed())
                            <span class="badge badge-error">Reversed</span>
                            @if($payment->reversal_reason)
                                <div style="font-size:11px;color:#94a3b8;">{{ $payment->reversal_reason }}</div>
                            @endif
                        @else
                            <span class="badge badge-success">Completed</span>
                        @endif
                    </td>
                    <td style="text-align:right;">
                        @if(! $payment->isReversed() && admin_can('manual_invoice_record_payment'))
                        <form method="POST" action="{{ route('admin.manual-invoices.payments.reverse', $payment) }}" onsubmit="return confirm('Reverse this payment? The outstanding balance will be restored and the action logged.');">
                            @csrf
                            <input type="hidden" name="reversal_reason" value="Reversed by administrator">
                            <button type="submit" class="btn btn-outline btn-sm">Reverse</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:20px;">No payments recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="page-card" style="margin-top:20px;">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Audit trail</h3>
            <p class="page-card-subtitle">Every action on this invoice, newest first</p>
        </div>
    </div>
    <div class="page-card-body">
        <ul class="mi-log">
            @forelse($manualInvoice->activityLogs as $log)
            <li>
                <strong>{{ ucfirst(str_replace('_', ' ', $log->action)) }}</strong>
                — {{ $log->description }}
                <time>{{ $log->created_at?->format('d M Y H:i') }} · {{ $log->admin?->name ?? 'System' }} · {{ $log->ip_address ?: 'no IP' }}</time>
            </li>
            @empty
            <li>No activity recorded yet.</li>
            @endforelse
        </ul>
    </div>
</div>

{{-- Send modal --}}
<div class="modal-overlay" id="sendModal">
    <div class="modal-box" style="text-align:left;max-width:520px;">
        <h3 class="modal-title">Send invoice</h3>
        <form method="POST" action="{{ route('admin.manual-invoices.send', $manualInvoice) }}">
            @csrf
            <div class="form-group">
                <label class="form-label">Channel</label>
                <select name="channel" class="form-select" required>
                    <option value="email">Email with PDF attachment</option>
                    <option value="whatsapp">WhatsApp share link</option>
                    <option value="link">Generate secure link only</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Email recipient (optional override)</label>
                <input type="email" name="recipient" class="form-input" value="{{ $manualInvoice->customer_email }}" placeholder="customer@example.com">
            </div>
            <p style="font-size:12px;color:#64748b;">The customer receives a signed link that expires in 30 days. No account is required.</p>
            <div class="modal-actions" style="margin-top:16px;">
                <button type="button" class="modal-btn cancel" onclick="closeModal('sendModal')">Cancel</button>
                <button type="submit" class="modal-btn" style="background:#10b981;color:#fff;">Send</button>
            </div>
        </form>
    </div>
</div>

{{-- Payment modal --}}
<div class="modal-overlay" id="paymentModal">
    <div class="modal-box" style="text-align:left;max-width:520px;">
        <h3 class="modal-title">Record payment</h3>
        <p class="modal-text" style="margin-bottom:16px;">Outstanding balance: <strong>{{ format_currency($manualInvoice->outstanding_balance) }}</strong></p>
        <form method="POST" action="{{ route('admin.manual-invoices.payments.store', $manualInvoice) }}">
            @csrf
            <div class="form-group">
                <label class="form-label">Amount</label>
                <input type="number" step="0.01" min="0.01" max="{{ $manualInvoice->outstanding_balance }}" name="amount" class="form-input" required>
            </div>
            <div class="form-group">
                <label class="form-label">Method</label>
                <select name="payment_method" class="form-select" required>
                    @foreach($paymentMethods as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Payment date</label>
                <input type="date" name="payment_date" class="form-input" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required>
            </div>
            <div class="form-group">
                <label class="form-label">Reference (optional)</label>
                <input type="text" name="payment_reference" class="form-input" placeholder="Teller / transfer reference">
            </div>
            <div class="form-group">
                <label class="form-label">Notes (optional)</label>
                <input type="text" name="notes" class="form-input">
            </div>
            <div class="modal-actions" style="margin-top:16px;">
                <button type="button" class="modal-btn cancel" onclick="closeModal('paymentModal')">Cancel</button>
                <button type="submit" class="modal-btn" style="background:#10b981;color:#fff;">Record payment</button>
            </div>
        </form>
    </div>
</div>

{{-- Cancel modal --}}
<div class="modal-overlay" id="cancelModal">
    <div class="modal-box" style="text-align:left;max-width:520px;">
        <h3 class="modal-title">Cancel invoice</h3>
        <p class="modal-text" style="margin-bottom:16px;">The invoice stays on record with a full audit trail. This cannot be undone.</p>
        <form method="POST" action="{{ route('admin.manual-invoices.cancel', $manualInvoice) }}">
            @csrf
            <div class="form-group">
                <label class="form-label">Reason</label>
                <textarea name="cancellation_reason" class="form-input" rows="3" required minlength="3" maxlength="500"></textarea>
            </div>
            <div class="modal-actions" style="margin-top:16px;">
                <button type="button" class="modal-btn cancel" onclick="closeModal('cancelModal')">Keep invoice</button>
                <button type="submit" class="modal-btn" style="background:#dc2626;color:#fff;">Cancel invoice</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openModal(id) { document.getElementById(id).classList.add('active'); }
    function closeModal(id) { document.getElementById(id).classList.remove('active'); }
    document.querySelectorAll('.modal-overlay').forEach(function (overlay) {
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) overlay.classList.remove('active');
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            document.querySelectorAll('.modal-overlay.active').forEach(function (overlay) { overlay.classList.remove('active'); });
        }
    });
</script>
@endsection
