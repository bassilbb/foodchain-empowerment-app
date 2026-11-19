<?php

namespace App\Http\Requests\Admin;

use App\Models\ManualInvoicePayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordManualInvoicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('admin')->check() && auth('admin')->user()->hasPermission('manual_invoice_record_payment');
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'payment_method' => ['required', Rule::in(array_keys(ManualInvoicePayment::PAYMENT_METHODS))],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
