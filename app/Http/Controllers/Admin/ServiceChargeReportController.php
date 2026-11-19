<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ServiceChargeRevenueExport;
use App\Http\Controllers\Controller;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\Product;
use App\Models\ServiceChargeTransaction;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

class ServiceChargeReportController extends Controller
{
    private const SORTABLE = [
        'transaction_date', 'order_number', 'product_name', 'quantity',
        'original_unit_price', 'rate_percent', 'total_service_charge', 'order_status',
    ];

    public function index(Request $request)
    {
        $this->authorise();

        $filters = $this->filters($request);
        $rows = $this->query($filters)->get();
        $stats = $this->stats($rows, $filters);

        $table = $this->query($filters)
            ->orderBy($filters['sort_by'], $filters['sort_order'])
            ->paginate(25)
            ->withQueryString();

        return view('admin.reports.service-charge-revenue', compact(
            'filters', 'stats', 'table', 'rows'
        ) + [
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'customers' => User::orderBy('first_name')->get(['id', 'first_name', 'last_name', 'email']),
        ]);
    }

    public function export(Request $request, string $format)
    {
        $this->authorise();

        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);

        $filters = $this->filters($request);
        $rows = $this->query($filters)
            ->orderBy($filters['sort_by'], $filters['sort_order'])
            ->get();

        $stats = $this->stats($rows, $filters);
        $exportRows = $rows->map(fn (ServiceChargeTransaction $row) => $this->row($row))->all();

        if ($format === 'csv') {
            $handle = fopen('php://temp', 'r+');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Date', 'Order No.', 'Product', 'Quantity', 'Original Price',
                'Rate', 'Service Charge Revenue', 'Refunded', 'Net Revenue',
                'Order Status', 'Payment Status',
            ]);

            foreach ($exportRows as $row) {
                fputcsv($handle, array_values($row));
            }

            rewind($handle);
            $content = stream_get_contents($handle);
            fclose($handle);

            return response($content, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="service-charge-revenue.csv"',
            ]);
        }

        if ($format === 'xlsx') {
            return Excel::download(
                new ServiceChargeRevenueExport($exportRows),
                'service-charge-revenue.xlsx'
            );
        }

        return Pdf::loadView('admin.reports.service-charge-revenue-pdf', [
            'rows' => $exportRows,
            'filters' => $filters,
            'stats' => $stats,
        ])->setPaper('a4', 'landscape')
            ->download('service-charge-revenue.pdf');
    }

    private function authorise(): void
    {
        abort_unless(auth('admin')->user()?->hasPermission('view_reports'), 403);
    }

    /**
     * Resolve named presets and custom ranges into sanitised filter values.
     */
    private function filters(Request $request): array
    {
        $preset = $request->get('preset', 'month');
        $now = now();

        [$from, $to] = match ($preset) {
            'today' => [$now->copy()->startOfDay(), $now->copy()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'week' => [$now->copy()->startOfWeek(), $now->copy()],
            'last_week' => [$now->copy()->subWeek()->startOfWeek(), $now->copy()->subWeek()->endOfWeek()],
            'month' => [$now->copy()->startOfMonth(), $now->copy()],
            'last_month' => [$now->copy()->subMonth()->startOfMonth(), $now->copy()->subMonth()->endOfMonth()],
            'year' => [$now->copy()->startOfYear(), $now->copy()],
            default => [$now->copy()->startOfMonth(), $now->copy()],
        };

        if ($request->filled('date_from')) {
            $from = Carbon::parse($request->input('date_from'))->startOfDay();
        }

        if ($request->filled('date_to')) {
            $to = Carbon::parse($request->input('date_to'))->endOfDay();
        }

        return [
            'preset' => in_array($preset, [
                'today', 'yesterday', 'week', 'last_week', 'month', 'last_month', 'year', 'custom',
            ], true) ? $preset : 'month',
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'product_id' => $request->input('product_id'),
            'category_id' => $request->input('category_id'),
            'order_number' => trim((string) $request->input('order_number', '')),
            'user_id' => $request->input('user_id'),
            'rate' => $request->input('rate'),
            'payment_status' => $request->input('payment_status'),
            'search' => trim((string) $request->input('search', '')),
            'sort_by' => in_array($request->input('sort_by'), self::SORTABLE, true)
                ? $request->input('sort_by')
                : 'transaction_date',
            'sort_order' => $request->input('sort_order') === 'asc' ? 'asc' : 'desc',
        ];
    }

    private function query(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $query = ServiceChargeTransaction::query()
            ->whereBetween('transaction_date', [
                Carbon::parse($filters['date_from'])->startOfDay(),
                Carbon::parse($filters['date_to'])->endOfDay(),
            ]);

        if ($filters['product_id']) {
            $query->where('product_id', $filters['product_id']);
        }

        if ($filters['category_id']) {
            $query->where('category_id', $filters['category_id']);
        }

        if ($filters['order_number'] !== '') {
            $query->where('order_number', 'like', '%'.$filters['order_number'].'%');
        }

        if ($filters['user_id']) {
            $query->where('user_id', $filters['user_id']);
        }

        if ($filters['rate'] !== null && $filters['rate'] !== '') {
            $query->where('rate_percent', (float) $filters['rate']);
        }

        if ($filters['payment_status']) {
            $query->where('payment_status', $filters['payment_status']);
        }

        if ($filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($search) {
                $q->where('product_name', 'like', $search)
                    ->orWhere('order_number', 'like', $search);
            });
        }

        return $query;
    }

    private function stats(Collection $rows, array $filters): array
    {
        $recognised = $rows->filter(fn (ServiceChargeTransaction $row) =>
            in_array($row->status, ServiceChargeTransaction::GROSS_STATUSES, true));

        $gross = (float) $recognised->sum(fn ($row) => (float) $row->total_service_charge);
        $refunds = (float) $recognised->sum(fn ($row) => (float) $row->refunded_amount);
        $net = round($gross - $refunds, 2);

        $now = now();
        $inWindow = fn (Collection $collection, Carbon $start, Carbon $end) => $collection->filter(
            fn (ServiceChargeTransaction $row) => $row->transaction_date
                && $row->transaction_date->between($start, $end)
        );

        $today = $inWindow($recognised, $now->copy()->startOfDay(), $now->copy())->sum(
            fn ($row) => (float) $row->total_service_charge - (float) $row->refunded_amount
        );
        $week = $inWindow($recognised, $now->copy()->startOfWeek(), $now->copy())->sum(
            fn ($row) => (float) $row->total_service_charge - (float) $row->refunded_amount
        );
        $month = $inWindow($recognised, $now->copy()->startOfMonth(), $now->copy())->sum(
            fn ($row) => (float) $row->total_service_charge - (float) $row->refunded_amount
        );

        $rateRows = $recognised->groupBy(fn ($row) => (float) $row->rate_percent);

        // Rates are snapshot per transaction, so report bands follow the actual
        // data instead of hardcoding 5%/3% (which breaks after a config change).
        $rateBands = $rateRows
            ->map(function (Collection $group, $rate) {
                $gross = (float) $group->sum(fn ($row) => (float) $row->total_service_charge);
                $refunds = (float) $group->sum(fn ($row) => (float) $row->refunded_amount);
                $rate = (float) $rate;

                return [
                    'rate' => $rate,
                    'label' => rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.').'%',
                    'gross' => round($gross, 2),
                    'refunds' => round($refunds, 2),
                    'net' => round($gross - $refunds, 2),
                ];
            })
            ->filter(fn (array $band) => $band['rate'] > 0)
            ->sortByDesc('rate')
            ->values()
            ->all();

        $topProducts = $recognised
            ->groupBy(fn ($row) => $row->product_id.'|'.$row->product_name)
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'name' => $first->product_name,
                    'quantity' => (int) $group->sum('quantity'),
                    'gross' => round((float) $group->sum(fn ($r) => (float) $r->total_service_charge), 2),
                    'net' => round($group->sum(fn ($r) =>
                        (float) $r->total_service_charge - (float) $r->refunded_amount), 2),
                ];
            })
            ->sortByDesc('net')
            ->take(10)
            ->values()
            ->all();

        return [
            'gross' => round($gross, 2),
            'refunds' => round($refunds, 2),
            'net' => $net,
            'today' => round((float) $today, 2),
            'week' => round((float) $week, 2),
            'month' => round((float) $month, 2),
            'orders' => $recognised->pluck('order_id')->unique()->count(),
            'products_sold' => (int) $recognised->sum('quantity'),
            'rate_5' => round((float) ($rateRows->get(5.0)?->sum(fn ($r) => (float) $r->total_service_charge) ?? 0), 2),
            'rate_3' => round((float) ($rateRows->get(3.0)?->sum(fn ($r) => (float) $r->total_service_charge) ?? 0), 2),
            'rate_bands' => $rateBands,
            'daily' => $this->series($recognised, 'Y-m-d', 'daily'),
            'weekly' => $this->series($recognised, 'o-W', 'weekly'),
            'monthly' => $this->series($recognised, 'Y-m', 'monthly'),
            'orders_series' => $this->series($recognised, 'Y-m-d', 'orders'),
            'top_products' => $topProducts,
            'filters' => $filters,
        ];
    }

    /**
     * Build a zero-filled chart series from the filtered transaction rows.
     */
    private function series(Collection $rows, string $format, string $mode): array
    {
        $buckets = [];

        foreach ($rows as $row) {
            if (! $row->transaction_date) {
                continue;
            }

            $key = $row->transaction_date->format($format);

            if (! isset($buckets[$key])) {
                $buckets[$key] = ['revenue' => 0.0, 'orders' => 0];
            }

            $buckets[$key]['revenue'] += (float) $row->total_service_charge - (float) $row->refunded_amount;
            $buckets[$key]['orders']++;
        }

        ksort($buckets);

        return collect($buckets)->map(fn ($bucket, $key) => [
            'label' => $key,
            'revenue' => round($bucket['revenue'], 2),
            'orders' => $mode === 'orders' ? $bucket['orders'] : 0,
        ])->values()->all();
    }

    private function row(ServiceChargeTransaction $row): array
    {
        $cells = [
            'Date' => optional($row->transaction_date)->format('Y-m-d H:i'),
            'Order No.' => $row->order_number,
            'Product' => $row->product_name,
            'Quantity' => (int) $row->quantity,
            'Original Price' => number_format((float) $row->original_unit_price, 2, '.', ''),
            'Rate' => number_format((float) $row->rate_percent, 2, '.', '').'%',
            'Service Charge Revenue' => number_format((float) $row->total_service_charge, 2, '.', ''),
            'Refunded' => number_format((float) $row->refunded_amount, 2, '.', ''),
            'Net Revenue' => number_format(
                (float) $row->total_service_charge - (float) $row->refunded_amount, 2, '.', ''),
            'Order Status' => $row->order_status,
            'Payment Status' => $row->payment_status,
        ];

        // Vendor-controlled text must not become a spreadsheet formula.
        return array_map(fn ($value) => $this->safeCell($value), $cells);
    }

    private function safeCell($value)
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
