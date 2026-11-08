<?php

namespace App\Http\Requests;

use App\Enums\BillingCycle;
use App\Enums\DealStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DealRequest extends FormRequest
{
    public function authorize(): bool
    {
        $deal = $this->route('deal');

        return $deal ? $this->user()->can('update', $deal) : $this->user()->can('create', Deal::class);
    }

    protected function prepareForValidation(): void
    {
        // Sales staff always record their own sales. A manager's form sends Sold by empty until someone
        // is picked, and that stays an error on a new sale: the seller is a choice, never a default.
        $leftEmpty = $this->user()->isManager() && $this->has('sold_by') && blank($this->input('sold_by')) && ! $this->route('deal');
        if (! $leftEmpty && (! $this->user()->isManager() || blank($this->input('sold_by')))) {
            $this->merge(['sold_by' => $this->route('deal')?->sold_by ?? $this->user()->id]);
        }
        // Only those who run installs pick the engineer.
        if (! $this->user()->runsInstalls()) {
            // replace() works on the input source (form or JSON body); input() also reads the query string.
            $this->replace($this->except('engineer_id'));
            $this->query->remove('engineer_id');
        }
        // Only administrators change money already received; a blank added row is nothing.
        if (! $this->user()->hasPermission(Permission::EditPayments) || ! $this->route('deal')) {
            $this->replace($this->except('payments'));
            $this->query->remove('payments');
        } elseif ($this->has('payments')) {
            $this->merge(['payments' => collect($this->input('payments', []))
                ->filter(fn ($row) => is_array($row) && (filled($row['id'] ?? null) || filled($row['amount'] ?? null)))
                ->all()]);
        }
        $this->merge([
            'items' => collect($this->input('items', []))
                ->filter(fn ($row) => is_array($row) && (filled($row['name'] ?? null) || filled($row['product_id'] ?? null)))
                ->values()->all(),
        ]);
    }

    public function rules(): array
    {
        $isNew = ! $this->route('deal');

        return [
            'owner_name' => ['required', 'string', 'max:150'],
            'business_name' => ['nullable', 'string', 'max:190'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9০-৯+\-\s()]{6,30}$/u', function ($attribute, $value, $fail) {
                if (strlen((string) Customer::normalizePhone((string) $value)) < 6) {
                    $fail('Write the full phone number.');
                }
            }],
            'alt_phone' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:500'],
            'district' => ['nullable', 'string', 'max:80'],
            'business_type' => ['nullable', 'string', 'max:80'],
            'emergency_contact' => ['nullable', 'string', 'max:60'],
            'website' => ['nullable', 'url:http,https', 'max:190'],
            'nid_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 ]+$/'],
            'logo_received' => ['boolean'],
            'card_received' => ['boolean'],
            'requirement_text' => [$isNew ? 'nullable' : 'prohibited', 'string', 'max:10000'],
            'checked_ok' => [Rule::excludeIf(blank($this->input('requirement_text'))), 'accepted'],

            // The lists people pick from, plus whoever is already on this sale.
            'sold_by' => ['required', $this->pickable('sellers', 'sold_by')],
            'engineer_id' => ['nullable', $this->pickable('engineers', 'engineer_id')],
            'sale_date' => ['required', 'date', 'before_or_equal:today'],
            'software_price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:10000000', function ($attribute, $value, $fail) {
                $devices = collect($this->input('items', []))->sum(fn ($row) => max(1, (int) ($row['quantity'] ?? 1)) * (float) ($row['unit_price'] ?? 0));
                if ((float) $value > (float) $this->input('software_price') + $devices + 0.009) {
                    $fail('The discount is more than the sale value.');
                }
            }],
            'maintenance_fee' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'billing_cycle' => ['required', Rule::enum(BillingCycle::class)],
            'branches' => ['required', 'integer', 'min:1', 'max:200'],
            'install_date' => [Rule::requiredIf(fn () => in_array($this->route('deal')?->status, [DealStatus::Scheduled, DealStatus::InProgress], true)), 'nullable', 'date'],
            'install_note' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],

            'items' => ['array', 'max:30'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],

            'advance' => [$isNew ? 'nullable' : 'prohibited', 'numeric', 'min:0', 'max:10000000'],
            'payments' => ['sometimes', 'array', 'max:60'],
            'payments.*.id' => ['nullable', 'integer'],
            'payments.*.type' => ['required', Rule::enum(PaymentType::class)->only(PaymentType::recordable())],
            'payments.*.amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.paid_on' => ['required', 'date', 'before_or_equal:today'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'payments.*.remove' => ['nullable', 'boolean'],
            'advance_method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'checked_ok.accepted' => 'Tick the box once you have checked the filled details against the requirement.',
            'sold_by.required' => 'Pick who sold it, or add them as a new salesperson.',
        ];
    }

    public function attributes(): array
    {
        return ['payments.*.amount' => 'payment amount', 'payments.*.paid_on' => 'payment date', 'payments.*.type' => 'payment type', 'payments.*.method' => 'payment method', 'checked_ok' => 'check box', 'nid_number' => 'NID number', 'owner_name' => 'client name', 'sold_by' => 'sold by', 'engineer_id' => 'engineer', 'items.*.unit_price' => 'device price'];
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if ($key === null) {
            $data['discount'] = $data['discount'] ?? 0;
            // A new sale left blank takes the usual charge; 0 typed in means no charge.
            $data['maintenance_fee'] = $data['maintenance_fee'] ?? ($this->route('deal') ? 0 : (float) setting('default_maintenance_fee', 500));
        }

        return $data;
    }

    private function pickable(string $scope, string $column)
    {
        return Rule::exists(User::class, 'id')->where(fn ($q) => $q
            ->whereIn('id', User::query()->{$scope}()->select('id'))
            ->orWhere('id', $this->route('deal')?->{$column} ?? 0));
    }
}
