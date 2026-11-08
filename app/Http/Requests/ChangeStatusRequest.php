<?php

namespace App\Http\Requests;

use App\Enums\DealStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends FormRequest
{
    /** "Assigned" is Scheduled with an engineer: the engineer becomes required. */
    protected function prepareForValidation(): void
    {
        if ($this->input('status') === 'assigned') {
            $this->merge(['status' => 'scheduled', 'assigning' => true]);
        }
    }

    public function authorize(): bool
    {
        $to = DealStatus::tryFrom((string) $this->input('status'));

        return $to && $this->user()->can('changeStatus', [$this->route('deal'), $to]);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(DealStatus::class)],
            'install_date' => ['required_if:status,scheduled', 'nullable', 'date'],
            'installed_at' => ['nullable', 'date', 'before_or_equal:today'],
            'engineer_id' => [$this->boolean('assigning') ? 'required' : 'nullable', Rule::exists(User::class, 'id')->where(fn ($q) => $q->whereIn('id', User::query()->engineers()->select('id'))->orWhere('id', $this->route('deal')?->engineer_id ?? 0))],
            'cancel_reason' => ['required_if:status,cancelled', 'nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'install_date.required_if' => 'Pick the install date.',
            'engineer_id.required' => 'Pick the engineer.',
            'cancel_reason.required_if' => 'Write why the sale was cancelled.',
        ];
    }
}
