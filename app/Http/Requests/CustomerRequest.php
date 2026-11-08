<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('customer'));
    }

    public function rules(): array
    {
        return [
            'owner_name' => ['required', 'string', 'max:150'],
            'business_name' => ['nullable', 'string', 'max:190'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9০-৯+\-\s()]{6,30}$/u'],
            'alt_phone' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'emergency_contact' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:500'],
            'district' => ['nullable', 'string', 'max:80'],
            'business_type' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'url:http,https', 'max:190'],
            'nid_number' => ['nullable', 'string', 'max:30'],
            'nid_received' => ['boolean'],
            'logo_received' => ['boolean'],
            'card_received' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'card' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }

    public function attributes(): array
    {
        return ['owner_name' => 'client name', 'nid_number' => 'NID number', 'card' => 'visiting card'];
    }
}
