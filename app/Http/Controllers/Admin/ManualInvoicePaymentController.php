<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordManualInvoicePaymentRequest;
use App\Models\ManualInvoice;
use App\Models\ManualInvoicePayment;
use App\Services\ManualInvoiceService;
use Illuminate\Http\Request;

class ManualInvoicePaymentController extends Controller
{
    public function __construct(private ManualInvoiceService $service) {}

    public function store(RecordManualInvoicePaymentRequest $request, ManualInvoice $manualInvoice)
    {
        try {
            $this->service->recordPayment($manualInvoice, $request->validated(), auth('admin')->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return redirect()
            ->route('admin.manual-invoices.show', $manualInvoice)
            ->with('success', 'Payment recorded. Outstanding balance updated.');
    }

    public function reverse(Request $request, ManualInvoicePayment $payment)
    {
        abort_unless(
            auth('admin')->user()?->hasPermission('manual_invoice_record_payment'),
            403,
            'You do not have permission to reverse payments.'
        );

        $data = $request->validate([
            'reversal_reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->reversePayment($payment, auth('admin')->user(), $data['reversal_reason'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return redirect()
            ->route('admin.manual-invoices.show', $payment->manual_invoice_id)
            ->with('success', 'Payment reversed and outstanding balance restored.');
    }
}
