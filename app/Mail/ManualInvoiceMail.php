<?php

namespace App\Mail;

use App\Models\ManualInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ManualInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ManualInvoice $invoice,
        public string $pdfContents,
        public string $publicUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Invoice '.$this->invoice->invoice_number.' from '.app_name(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.manual-invoice',
            with: [
                'invoice' => $this->invoice,
                'publicUrl' => $this->publicUrl,
            ],
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdfContents, $this->invoice->invoice_number.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
