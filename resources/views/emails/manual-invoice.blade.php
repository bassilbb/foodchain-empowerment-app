<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #0f766e; color: #fff; padding: 28px; text-align: center; border-radius: 8px 8px 0 0; }
        .header h1 { margin: 0; font-size: 22px; }
        .content { background: #f9fafb; padding: 28px; border-radius: 0 0 8px 8px; }
        .amount { font-size: 30px; font-weight: bold; color: #0f766e; text-align: center; margin: 18px 0; }
        .details { background: #fff; padding: 18px; border-radius: 8px; margin: 18px 0; }
        .detail-row { display: flex; justify-content: space-between; padding: 9px 0; border-bottom: 1px solid #e5e7eb; font-size: 14px; }
        .detail-row:last-child { border-bottom: none; }
        .btn { display: inline-block; background: #0f766e; color: #fff; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 8px; font-weight: 600; }
        .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #6b7280; }
        .muted { color: #6b7280; font-size: 13px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Invoice {{ $invoice->invoice_number }}</h1>
        <div>{{ app_name() }}</div>
    </div>
    <div class="content">
        <p>Hello {{ $invoice->customer_name }},</p>
        <p>Please find your invoice attached. You can also view and download it securely online.</p>

        <div class="amount">{{ format_currency($invoice->outstanding_balance) }} due</div>

        <div class="details">
            <div class="detail-row">
                <span><strong>Invoice number</strong></span>
                <span>{{ $invoice->invoice_number }}</span>
            </div>
            <div class="detail-row">
                <span><strong>Invoice date</strong></span>
                <span>{{ optional($invoice->invoice_date)->format('d M Y') }}</span>
            </div>
            <div class="detail-row">
                <span><strong>Due date</strong></span>
                <span>{{ optional($invoice->due_date)->format('d M Y') ?? 'On receipt' }}</span>
            </div>
            <div class="detail-row">
                <span><strong>Invoice total</strong></span>
                <span>{{ format_currency($invoice->grand_total) }}</span>
            </div>
            <div class="detail-row">
                <span><strong>Amount paid</strong></span>
                <span>{{ format_currency($invoice->amount_paid) }}</span>
            </div>
        </div>

        <p style="text-align:center;">
            <a class="btn" href="{{ $publicUrl }}">View invoice online</a>
        </p>
        <p class="muted" style="text-align:center;">This secure link expires in 30 days. No account is required.</p>

        <p class="muted">Please quote <strong>{{ $invoice->invoice_number }}</strong> as your payment reference. If you have any questions, simply reply to this email.</p>
    </div>
    <div class="footer">
        {{ app_name() }} · This is a computer-generated invoice.
    </div>
</body>
</html>
