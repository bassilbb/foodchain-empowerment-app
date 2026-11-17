<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ManualInvoicesExport;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\ManualInvoice;
use App\Models\ManualInvoicePayment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

class ManualInvoiceReportController extends Controller
{
    public function index(Request $request)
    {
        $this->authorise();

        $filters = $this->filters($request);
        $invoices = $this->query($filters)->with('creator')->get();
        $stats = $this->stats($filters, $invoices);
        $groups = $this->group($invoices, $filters, $request->query('group', 'daily'));

        $listing = $this->query($filters)
            ->with('creator')
            ->latest('invoice_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $officers = AdminUser::orderBy('name')->get(['id', 'name']);
        $customers = User::orderBy('first_name')->limit(300)->get(['id', 'first_name', 'last_name', 'phone']);

        return view('admin.manual-invoice-reports.index', compact(
            'listing', 'stats', 'groups', 'filters', 'officers', 'customers'
        ));
    }

    public function export(Request $request, string $format)
    {
        $this->authorise();

        $filters = $this->filters($request);
        $invoices = $this->query($filters)->with('creator')->get();
        $rows = $invoices->map(fn (ManualInvoice $invoice) => $this->row($invoice))->all();

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, [
                    'Invoice Number', 'Invoice Date', 'Due Date', 'Customer', 'Phone', 'Officer',
                    'Subtotal', 'Service Charge', 'Delivery Fee', 'Discount', 'Grand Total',
                    'Amount Paid', 'Outstanding', 'Payment Status', 'Invoice Status', 'Source',
                ]);

                foreach ($rows as $row) {
                    fputcsv($out, [
                        $row['invoice_number'], $row['invoice_date'], $row['due_date'], $row['customer_name'],
                        $row['customer_phone'], $row['officer'], $row['subtotal'], $row['service_charge_amount'],
                        $row['delivery_fee'], $row['discount_amount'], $row['grand_total'], $row['amount_paid'],
                        $row['outstanding_balance'], $row['payment_status'], $row['status'], 'Manual Invoice',
                    ]);
                }

                fclose($out);
            }, 'manual-invoices-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
        }

        if ($format === 'pdf') {
            $stats = $this->stats($filters, $invoices);

            return Pdf::loadView('admin.manual-invoice-reports.pdf', [
                'rows' => $rows,
                'stats' => $stats,
                'filters' => $filters,
            ])
                ->setPaper('a4', 'landscape')
                ->setOption(['defaultFont' => 'DejaVu Sans'])
                ->download('manual-invoices-'.now()->format('Ymd-His').'.pdf');
        }

        return Excel::download(
            new ManualInvoicesExport($rows),
            'manual-invoices-'.now()->format('Ymd-His').'.xlsx'
        );
    }

    private function authorise(): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            $admin && $admin->hasPermission('manual_invoice_view'),
            403,
            'You do not have permission to view manual invoice reports.'
        );
    }

    private function filters(Request $request): array
    {
        return [
            'date_from' => $request->query('date_from', now()->startOfMonth()->toDateString()),
            'date_to' => $request->query('date_to', now()->toDateString()),
            'created_by' => $request->query('created_by'),
            'customer_id' => $request->query('customer_id'),
            'status' => $request->query('status'),
            'search' => $request->query('search'),
        ];
    }

    private function query(array $filters)
    {
        return ManualInvoice::query()->filter([
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
            'created_by' => $filters['created_by'],
            'customer_id' => $filters['customer_id'],
            'status' => $filters['status'],
            'search' => $filters['search'],
        ]);
    }

    private function stats(array $filters, $invoices): array
    {
        $issued = $invoices->where('status', ManualInvoice::STATUS_ISSUED);

        $collected = ManualInvoicePayment::query()
            ->where('status', 'completed')
            ->whereDate('payment_date', '>=', $filters['date_from'])
            ->whereDate('payment_date', '<=', $filters['date_to'])
            ->whereHas('invoice', function ($query) use ($filters) {
                $query->when($filters['created_by'], fn ($q, $id) => $q->where('created_by', $id))
                    ->when($filters['customer_id'], fn ($q, $id) => $q->where('customer_id', $id))
                    ->when($filters['search'], function ($q, $search) {
                        $like = '%'.$search.'%';
                        $q->where('invoice_number', 'like', $like);
                    });
            })
            ->sum('amount');

        return [
            'count' => $issued->count(),
            'invoiced' => round((float) $issued->sum('grand_total'), 2),
            'collected' => round((float) $collected, 2),
            'outstanding' => round((float) $issued->sum('outstanding_balance'), 2),
            'service_charges' => round((float) $issued->sum('service_charge_amount'), 2),
            'delivery_fees' => round((float) $issued->sum('delivery_fee'), 2),
            'discounts' => round((float) $issued->sum('discount_amount'), 2),
            'cancelled' => $invoices->where('status', ManualInvoice::STATUS_CANCELLED)->count(),
        ];
    }

    /**
     * Grouping happens in PHP so the report behaves identically on MySQL and
     * SQLite (DATE_FORMAT is MySQL-only and previously broke the test suite).
     */
    private function group($invoices, array $filters, string $period): array
    {
        $period = in_array($period, ['daily', 'weekly', 'monthly'], true) ? $period : 'daily';

        $payments = ManualInvoicePayment::query()
            ->where('status', 'completed')
            ->whereDate('payment_date', '>=', $filters['date_from'])
            ->whereDate('payment_date', '<=', $filters['date_to'])
            ->get(['payment_date', 'amount'])
            ->groupBy(fn ($payment) => $this->periodKey(Carbon::parse($payment->payment_date), $period))
            ->map(fn ($rows) => round((float) $rows->sum('amount'), 2));

        return $invoices
            ->groupBy(fn (ManualInvoice $invoice) => $this->periodKey($invoice->invoice_date, $period))
            ->map(function ($rows, $key) use ($payments, $period) {
                return [
                    'key' => $key,
                    'label' => $this->periodLabel($key, $period),
                    'count' => $rows->count(),
                    'invoiced' => round((float) $rows->where('status', ManualInvoice::STATUS_ISSUED)->sum('grand_total'), 2),
                    'collected' => (float) ($payments[$key] ?? 0),
                    'outstanding' => round((float) $rows->where('status', ManualInvoice::STATUS_ISSUED)->sum('outstanding_balance'), 2),
                    'service_charges' => round((float) $rows->where('status', ManualInvoice::STATUS_ISSUED)->sum('service_charge_amount'), 2),
                    'delivery_fees' => round((float) $rows->where('status', ManualInvoice::STATUS_ISSUED)->sum('delivery_fee'), 2),
                ];
            })
            ->sortKeysDesc()
            ->values()
            ->all();
    }

    private function periodKey(Carbon $date, string $period): string
    {
        return match ($period) {
            'monthly' => $date->format('Y-m'),
            'weekly' => $date->format('o-\WW'),
            default => $date->format('Y-m-d'),
        };
    }

    private function periodLabel(string $key, string $period): string
    {
        return match ($period) {
            'monthly' => Carbon::createFromFormat('Y-m', $key)->format('F Y'),
            'weekly' => 'Week '.substr($key, -2).', '.substr($key, 0, 4),
            default => Carbon::parse($key)->format('d M Y'),
        };
    }

    private function row(ManualInvoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => optional($invoice->invoice_date)->toDateString(),
            'due_date' => optional($invoice->due_date)->toDateString(),
            'customer_name' => $invoice->customer_name,
            'customer_phone' => $invoice->customer_phone,
            'officer' => $invoice->creator?->name ?? '—',
            'subtotal' => (float) $invoice->subtotal,
            'service_charge_amount' => (float) $invoice->service_charge_amount,
            'delivery_fee' => (float) $invoice->delivery_fee,
            'discount_amount' => (float) $invoice->discount_amount,
            'grand_total' => (float) $invoice->grand_total,
            'amount_paid' => (float) $invoice->amount_paid,
            'outstanding_balance' => (float) $invoice->outstanding_balance,
            'payment_status' => $invoice->status_label,
            'status' => ucfirst($invoice->status),
        ];
    }
}
