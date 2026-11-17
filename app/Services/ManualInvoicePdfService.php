<?php

namespace App\Services;

use App\Models\ManualInvoice;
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

        $pdf = Pdf::loadView('admin.manual-invoices.pdf', [
            'invoice' => $invoice,
            'logoData' => $this->logoDataUri(),
            'signatureData' => InvoiceSignature::dataUri(),
            'signatureDate' => InvoiceSignature::date($invoice),
            'company' => $this->companyDetails(),
            'banks' => $banks,
        ]);

        $pdf->setPaper('a4', 'portrait');

        $pdf->setOption([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'dpi' => 110,
        ]);

        return $pdf;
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

    public function companyDetails(): array
    {
        return [
            'name' => setting('app_name', 'FoodChain Marketplace'),
            'address' => setting('company_address', setting('address', 'Nigeria')),
            'phone' => setting('company_phone', setting('contact_phone', setting('phone', ''))),
            'email' => setting('company_email', setting('contact_email', setting('email', ''))),
            'website' => setting('company_website', setting('website', config('app.url'))),
            'rc_number' => setting('company_rc_number', setting('rc_number', '')),
        ];
    }

    /**
     * Dompdf cannot fetch the app's /serve-logo URL, so resolve the configured
     * logo from disk and inline it. Falls back to a typographic mark.
     */
    private function logoDataUri(): ?string
    {
        $logo = setting('site_logo');

        if (! $logo || str_starts_with((string) $logo, 'http')) {
            return null;
        }

        $candidates = [
            public_path('uploads/'.ltrim($logo, '/')),
            storage_path('app/public/'.ltrim($logo, '/')),
            public_path(ltrim($logo, '/')),
        ];

        foreach ($candidates as $path) {
            if (! is_file($path)) {
                continue;
            }

            $mime = @mime_content_type($path) ?: 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
        }

        return null;
    }
}
