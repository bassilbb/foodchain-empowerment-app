<?php

namespace App\Http\Controllers;

use App\Models\ManualInvoice;
use App\Services\ManualInvoicePdfService;
use App\Support\InvoiceBranding;
use App\Support\InvoiceSignature;
use Illuminate\Http\Request;

/**
 * Customer-facing invoice view. Access requires a signed, expiring URL that
 * contains only the invoice's random public token — no customer data and no
 * sequential identifier is exposed.
 */
class ManualInvoicePublicController extends Controller
{
    public function show(string $token)
    {
        $invoice = ManualInvoice::with(['items', 'completedPayments', 'customer'])
            ->where('public_token', $token)
            ->firstOrFail();

        $banks = \App\Models\BankAccount::getAllActive();

        return view('manual-invoices.public', [
            'invoice' => $invoice,
            'banks' => $banks,
            'logoUrl' => InvoiceBranding::logoUrl(),
            'company' => InvoiceBranding::companyDetails(),
            'signatureData' => InvoiceSignature::dataUri(),
            'signatureDate' => InvoiceSignature::date($invoice),
        ]);
    }

    public function pdf(string $token, ManualInvoicePdfService $pdfService)
    {
        $invoice = ManualInvoice::where('public_token', $token)->firstOrFail();

        return $pdfService->download($invoice);
    }
}
