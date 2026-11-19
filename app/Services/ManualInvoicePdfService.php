<?php

namespace App\Services;

use App\Models\ManualInvoice;
use App\Support\InvoiceBranding;
use App\Support\InvoiceSignature;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;

class ManualInvoicePdfService
{
    public function render(ManualInvoice $invoice): PdfDocument
    {
        $invoice->loadMissing(['items', 'completedPayments.recorder', 'customer', 'creator']);

        // Show the configured default remittance account. getAllActive() already
        // sorts defaults first, so this keeps their real bank on invoices
        // without hard-coding an account number in application code.
        $banks = \App\Models\BankAccount::getAllActive();
        $banks = ($default = $banks->firstWhere('is_default', true)) ? collect([$default]) : $banks;

        $pdf = Pdf::loadView('admin.manual-invoices.pdf', $this->viewData($invoice, $banks));

        $pdf->setPaper('a4', 'portrait');

        $pdf->setOption([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'dpi' => 110,
        ]);

        return $pdf;
    }

    /**
     * Data passed to the PDF Blade template. Public so tests can assert the
     * rendered document markup without rasterising the final PDF.
     */
    public function viewData(ManualInvoice $invoice, $banks = null): array
    {
        return [
            'invoice' => $invoice,
            'logoData' => InvoiceBranding::logoDataUri(),
            'signatureData' => InvoiceSignature::dataUri(),
            'signatureDate' => InvoiceSignature::date($invoice),
            'company' => InvoiceBranding::companyDetails(),
            'banks' => $banks ?? \App\Models\BankAccount::getAllActive(),
        ];
    }

    public function output(ManualInvoice $invoice): string
    {
        return $this->render($invoice)->output();
    }

    public function download(ManualInvoice $invoice)
    {
        return $this->render($invoice)->download($invoice->invoice_number.'.pdf');
    }

    public function stream(ManualInvoice $invoice)
    {
        return $this->render($invoice)->stream($invoice->invoice_number.'.pdf');
    }
}
