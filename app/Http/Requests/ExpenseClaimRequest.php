<?php

namespace App\Http\Requests;

use App\Enums\ExpenseCategory;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ExpenseClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ExpenseClaim::class);
    }

    protected function prepareForValidation(): void
    {
        // Engineers always claim for themselves.
        if (! $this->user()->runsInstalls()) {
            $this->merge(['user_id' => $this->user()->id]);
        }
        $this->merge([
            'items' => collect($this->input('items', []))
                ->filter(fn ($row) => is_array($row) && filled($row['amount'] ?? null))
                ->values()->all(),
        ]);
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', Rule::exists(User::class, 'id')],
            'deal_id' => ['nullable', 'integer', Rule::exists(Deal::class, 'id')],
            'spent_on' => ['required', 'date', 'before_or_equal:today', 'after:'.today()->subDays(90)->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:15'],
            'items.*.category' => ['required', Rule::enum(ExpenseCategory::class)],
            'items.*.amount' => ['required', 'numeric', 'min:1', 'max:100000'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'receipts' => ['nullable', 'array', 'max:3'],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                // An engineer can only claim against installs assigned to them that still take costs.
                $dealId = $this->input('deal_id');
                if ($dealId && ! $this->user()->runsInstalls()) {
                    $deal = Deal::whereKey($dealId)->where('engineer_id', $this->user()->id)->first();
                    if (! $deal) {
                        $validator->errors()->add('deal_id', 'Pick one of your own installs.');
                    } elseif (! $deal->acceptsCosts()) {
                        $validator->errors()->add('deal_id', 'Costs can be claimed only for planned or running installs, or within 60 days of finishing.');
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one cost with an amount.',
            'spent_on.after' => 'Costs older than 90 days need a manager to enter them.',
        ];
    }

    public function attributes(): array
    {
        return ['deal_id' => 'install', 'spent_on' => 'date', 'items.*.amount' => 'amount', 'items.*.category' => 'cost type', 'receipts.*' => 'receipt'];
    }
}
