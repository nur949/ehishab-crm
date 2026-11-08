<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('suppliers');
    }

    protected function prepareForValidation(): void
    {
        // A blank device row is nothing.
        $this->merge([
            'items' => collect($this->input('items', []))
                ->filter(fn ($row) => is_array($row) && (filled($row['name'] ?? null) || filled($row['product_id'] ?? null)))
                ->values()->all(),
        ]);
    }

    public function rules(): array
    {
        $isNew = ! $this->route('purchase');

        return [
            'supplier_id' => ['required', Rule::exists(Supplier::class, 'id')],
            'deal_id' => ['nullable', Rule::exists(Deal::class, 'id')->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $this->route('purchase')?->deal_id ?? 0))],
            'purchased_on' => ['required', 'date', 'before_or_equal:today'],
            'invoice_no' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['nullable', Rule::exists(Product::class, 'id')],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:10000000'],
            // Money handed over on the spot, for a purchase not bought on due.
            'paid_now' => [$isNew ? 'nullable' : 'prohibited', 'numeric', 'min:0', 'max:100000000'],
            'paid_method' => ['nullable', 'required_with:paid_now', Rule::enum(PaymentMethod::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one device.',
            'items.*.unit_cost.required' => 'Write the buying price of each device.',
        ];
    }

    public function attributes(): array
    {
        return ['supplier_id' => 'supplier', 'deal_id' => 'sale', 'items.*.unit_cost' => 'buying price', 'items.*.quantity' => 'quantity', 'paid_now' => 'paid now', 'paid_method' => 'payment method'];
    }
}
