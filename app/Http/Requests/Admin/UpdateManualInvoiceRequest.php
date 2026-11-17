<?php

namespace App\Http\Requests\Admin;

use App\Models\ManualInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateManualInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('admin')->check() && auth('admin')->user()->hasPermission('manual_invoice_edit');
    }

    /**
     * Hand-typed lines carry no catalogue id. Normalise blank / literal "null"
     * values so they are treated as a manual product line instead of failing
     * the integer rule.
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        foreach ($items as $index => $row) {
            if (! is_array($row) || ! array_key_exists('product_id', $row)) {
                continue;
            }

            $value = $row['product_id'];

            if ($value === '' || $value === 0 || $value === '0') {
                $items[$index]['product_id'] = null;
            } elseif (is_string($value) && in_array(strtolower(trim($value)), ['', 'null', 'undefined'], true)) {
                $items[$index]['product_id'] = null;
            }
        }

        $this->merge(['items' => $items]);
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:users,id'],
            'create_customer' => ['nullable', 'boolean'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:32'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'delivery_state' => ['nullable', 'string', 'max:100'],
            'delivery_city' => ['nullable', 'string', 'max:100'],
            'delivery_lga' => ['nullable', 'string', 'max:100'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],

            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],

            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:marketplace_products,id'],
            'items.*.product_name' => ['nullable', 'string', 'max:255'],
            'items.*.product_sku' => ['nullable', 'string', 'max:100'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],

            'service_charge_type' => ['required', Rule::in(ManualInvoice::SERVICE_CHARGE_TYPES)],
            'service_charge_value' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999'],

            'discount_type' => ['required', Rule::in(ManualInvoice::DISCOUNT_TYPES)],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999'],

            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
