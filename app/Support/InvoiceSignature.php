<?php

namespace App\Support;

use App\Models\ManualInvoice;
use Illuminate\Support\Carbon;

/**
 * The authorised signature printed on every manual invoice.
 *
 * The image lives inside resources/ so it is never exposed at a guessable
 * public URL. Documents receive it as an inline data URI, which works for the
 * dompdf renderer (it cannot fetch app URLs) and for the customer-facing HTML
 * view without needing a storage symlink.
 */
class InvoiceSignature
{
    public const PATH = 'images/manual-invoice-signature.png';

    public static function dataUri(): ?string
    {
        $path = resource_path(self::PATH);

        if (! is_file($path)) {
            return null;
        }

        $mime = @mime_content_type($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }

    /**
     * The date printed beside the signature. An invoice can be back-dated, so
     * the document date is used rather than the moment the PDF happens to be
     * generated.
     */
    public static function date(ManualInvoice $invoice): ?Carbon
    {
        return $invoice->invoice_date ?: $invoice->created_at;
    }
}
