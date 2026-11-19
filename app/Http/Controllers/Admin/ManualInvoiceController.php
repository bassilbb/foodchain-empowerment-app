<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreManualInvoiceRequest;
use App\Http\Requests\Admin\UpdateManualInvoiceRequest;
use App\Mail\ManualInvoiceMail;
use App\Models\AdminUser;
use App\Models\BankAccount;
use App\Models\ManualInvoice;
use App\Models\ManualInvoicePayment;
use App\Models\Marketplace\Product;
use App\Models\User;
use App\Services\ManualInvoicePdfService;
use App\Services\ManualInvoiceService;
use App\Support\InvoiceBranding;
use App\Support\InvoiceSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ManualInvoiceController extends Controller
{
    public function __construct(
        private ManualInvoiceService $service,
        private ManualInvoicePdfService $pdfService,
    ) {}

    public function index(Request $request)
    {
        $this->authorise('manual_invoice_view');

        $filters = $request->only([
            'search', 'status', 'invoice_status', 'customer_id', 'created_by', 'date_from', 'date_to',
        ]);

        $invoices = ManualInvoice::with(['creator', 'customer'])
            ->filter($filters)
            ->latest('invoice_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => ManualInvoice::count(),
            'value' => (float) ManualInvoice::issued()->sum('grand_total'),
            'paid' => ManualInvoice::paid()->count(),
            'unpaid' => ManualInvoice::unpaid()->count(),
            'partial' => ManualInvoice::partiallyPaid()->count(),
            'overdue' => ManualInvoice::overdue()->count(),
            'cancelled' => ManualInvoice::cancelled()->count(),
            'outstanding' => (float) ManualInvoice::whereIn('payment_status', ['unpaid', 'partial'])->sum('outstanding_balance'),
        ];

        $officers = AdminUser::orderBy('name')->get(['id', 'name', 'role']);
        $customers = User::orderBy('first_name')->limit(300)->get(['id', 'first_name', 'last_name', 'phone', 'email']);

        return view('admin.manual-invoices.index', compact('invoices', 'stats', 'officers', 'customers', 'filters'));
    }

    public function create(Request $request)
    {
        $this->authorise('manual_invoice_create');

        $products = $this->initialProducts();
        $customers = $this->customerOptions();
        $canOverride = $this->service->canOverridePrice(auth('admin')->user());

        return view('admin.manual-invoices.create', compact('products', 'customers', 'canOverride'));
    }

    public function store(StoreManualInvoiceRequest $request)
    {
        $invoice = $this->service->create($request->validated(), auth('admin')->user());

        return redirect()
            ->route('admin.manual-invoices.show', $invoice)
            ->with('success', 'Invoice '.$invoice->invoice_number.' generated successfully.');
    }

    public function show(ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_view');

        $manualInvoice->load([
            'items.product',
            'payments.recorder',
            'payments.reverser',
            'activityLogs.admin',
            'customer',
            'creator',
            'updater',
            'canceller',
        ]);

        $banks = BankAccount::getAllActive();
        $publicUrl = $this->service->publicUrl($manualInvoice);
        $paymentMethods = ManualInvoicePayment::PAYMENT_METHODS;
        $logoUrl = InvoiceBranding::logoUrl();
        $company = InvoiceBranding::companyDetails();
        $signatureData = InvoiceSignature::dataUri();
        $signatureDate = InvoiceSignature::date($manualInvoice);

        return view('admin.manual-invoices.show', compact(
            'manualInvoice', 'banks', 'publicUrl', 'paymentMethods',
            'logoUrl', 'company', 'signatureData', 'signatureDate'
        ));
    }

    public function edit(ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_edit');

        if ($manualInvoice->isCancelled()) {
            return redirect()
                ->route('admin.manual-invoices.show', $manualInvoice)
                ->with('error', 'Cancelled invoices cannot be edited.');
        }

        if ($manualInvoice->isPaid()) {
            return redirect()
                ->route('admin.manual-invoices.show', $manualInvoice)
                ->with('error', 'Fully paid invoices cannot be edited.');
        }

        $manualInvoice->load('items');
        $products = $this->initialProducts();
        $customers = $this->customerOptions();
        $canOverride = $this->service->canOverridePrice(auth('admin')->user());

        return view('admin.manual-invoices.edit', compact('manualInvoice', 'products', 'customers', 'canOverride'));
    }

    public function update(UpdateManualInvoiceRequest $request, ManualInvoice $manualInvoice)
    {
        $this->service->update($manualInvoice, $request->validated(), auth('admin')->user());

        return redirect()
            ->route('admin.manual-invoices.show', $manualInvoice)
            ->with('success', 'Invoice updated successfully.');
    }

    public function pdf(ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_view');

        return $this->pdfService->download($manualInvoice);
    }

    public function print(ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_view');

        return $this->pdfService->stream($manualInvoice);
    }

    public function send(Request $request, ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_send');

        $data = $request->validate([
            'channel' => ['required', 'in:email,whatsapp,link'],
            'recipient' => ['nullable', 'email', 'max:255'],
        ]);

        if ($manualInvoice->isCancelled()) {
            return back()->with('error', 'Cancelled invoices cannot be sent.');
        }

        $publicUrl = $this->service->publicUrl($manualInvoice);

        if ($data['channel'] === 'email') {
            $recipient = $data['recipient'] ?: $manualInvoice->customer_email;

            if (! $recipient) {
                return back()->with('error', 'This customer has no email address. Add one or share the secure link instead.');
            }

            $pdf = $this->pdfService->output($manualInvoice);

            Mail::to($recipient)->send(new ManualInvoiceMail($manualInvoice, $pdf, $publicUrl));

            $this->service->markSent($manualInvoice, 'email', $recipient, auth('admin')->user());

            return back()->with('success', 'Invoice emailed to '.$recipient.'.');
        }

        if ($data['channel'] === 'whatsapp') {
            $phone = preg_replace('/\D+/', '', (string) $manualInvoice->customer_phone);
            $message = $this->whatsappMessage($manualInvoice, $publicUrl);

            $this->service->markSent($manualInvoice, 'whatsapp', $manualInvoice->customer_phone, auth('admin')->user());

            return redirect()->away('https://wa.me/'.$phone.'?text='.rawurlencode($message));
        }

        $this->service->markSent($manualInvoice, 'link', $manualInvoice->customer_email ?: $manualInvoice->customer_phone, auth('admin')->user());

        return back()
            ->with('success', 'Secure invoice link generated. It expires in 30 days.')
            ->with('invoice_link', $publicUrl);
    }

    public function duplicate(ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_create');

        $copy = $this->service->duplicate($manualInvoice, auth('admin')->user());

        return redirect()
            ->route('admin.manual-invoices.show', $copy)
            ->with('success', 'Invoice duplicated as '.$copy->invoice_number.'. Payment history was not copied.');
    }

    public function cancel(Request $request, ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_cancel');

        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->cancel($manualInvoice, auth('admin')->user(), $data['cancellation_reason']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return redirect()
            ->route('admin.manual-invoices.show', $manualInvoice)
            ->with('success', 'Invoice cancelled. The record and audit trail have been retained.');
    }

    public function destroy(ManualInvoice $manualInvoice)
    {
        $this->authorise('manual_invoice_delete');

        try {
            $this->service->delete($manualInvoice, auth('admin')->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return redirect()
            ->route('admin.manual-invoices.index')
            ->with('success', 'Invoice deleted.');
    }

    /**
     * Catalogue lookup used by the dynamic product picker.
     */
    public function products(Request $request)
    {
        $admin = auth('admin')->user();

        abort_unless(
            $admin && ($admin->hasPermission('manual_invoice_create') || $admin->hasPermission('manual_invoice_edit')),
            403,
            'You do not have permission to browse the catalogue for invoices.'
        );

        $term = trim((string) $request->query('q', ''));

        $products = Product::with(['images', 'flashSaleItems.flashSale'])
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.$term.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('supplier_product_code', 'like', $like)
                        ->orWhere('barcode', 'like', $like);
                });
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->limit(25)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->unit,
                // The form shows the same customer price as the marketplace:
                // the service charge is already embedded, not a separate field.
                'base_price' => round((float) $product->selling_price, 2),
                'price' => round((float) $product->customer_price, 2),
                'image' => $product->primary_image?->url,
                'is_active' => (bool) $product->is_active && $product->approval_status === 'approved',
                'stock' => (int) $product->stock_quantity,
            ])
            ->values();

        return response()->json(['products' => $products]);
    }

    private function initialProducts()
    {
        return Product::with(['images', 'flashSaleItems.flashSale'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    private function customerOptions()
    {
        return User::orderBy('first_name')
            ->orderBy('last_name')
            ->limit(500)
            ->get(['id', 'first_name', 'last_name', 'phone', 'email', 'address', 'city', 'state']);
    }

    private function whatsappMessage(ManualInvoice $invoice, string $publicUrl): string
    {
        return sprintf(
            "Hello %s, your %s invoice %s for %s is ready. Due date: %s. View and download it securely here: %s",
            $invoice->customer_name,
            app_name(),
            $invoice->invoice_number,
            format_currency($invoice->grand_total),
            optional($invoice->due_date)->format('d M Y') ?? 'on receipt',
            $publicUrl,
        );
    }

    private function authorise(string $permission): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            $admin && $admin->hasPermission($permission),
            403,
            'You do not have permission to manage manual invoices.'
        );
    }
}
