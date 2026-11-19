<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ServiceChargeRevenueExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(private array $rows)
    {
    }

    public function collection()
    {
        return collect($this->rows);
    }

    public function headings(): array
    {
        return [
            'Date',
            'Order No.',
            'Product',
            'Quantity',
            'Original Price',
            'Rate',
            'Service Charge Revenue',
            'Refunded',
            'Net Revenue',
            'Order Status',
            'Payment Status',
        ];
    }

    public function map($row): array
    {
        return array_values($row);
    }
}
