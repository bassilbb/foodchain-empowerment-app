<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ManualInvoicesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(private array $rows) {}

    public function collection()
    {
        return collect($this->rows);
    }

    public function headings(): array
    {
        return [
            'Invoice Number',
            'Invoice Date',
            'Due Date',
            'Customer',
            'Phone',
            'Officer',
            'Subtotal',
            'Service Charge',
            'Delivery Fee',
            'Discount',
            'Grand Total',
            'Amount Paid',
            'Outstanding',
            'Payment Status',
            'Invoice Status',
            'Source',
        ];
    }

    public function map($row): array
    {
        return [
            $row['invoice_number'],
            $row['invoice_date'],
            $row['due_date'],
            $row['customer_name'],
            $row['customer_phone'],
            $row['officer'],
            $row['subtotal'],
            $row['service_charge_amount'],
            $row['delivery_fee'],
            $row['discount_amount'],
            $row['grand_total'],
            $row['amount_paid'],
            $row['outstanding_balance'],
            $row['payment_status'],
            $row['status'],
            'Manual Invoice',
        ];
    }
}
