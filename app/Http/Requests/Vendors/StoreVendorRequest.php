<?php

namespace App\Http\Requests\Vendors;

use App\Models\Vendor;
use Illuminate\Foundation\Http\FormRequest;

class StoreVendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Vendor::class) === true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('code'))) {
            $trimmedCode = mb_strtoupper(trim($this->input('code')), 'UTF-8');
            $updates['code'] = $trimmedCode === '' ? null : $trimmedCode;
        }

        if (is_string($this->input('phone'))) {
            $trimmedPhone = trim($this->input('phone'));
            $updates['phone'] = $trimmedPhone === '' ? null : $trimmedPhone;
        }

        if (is_string($this->input('address'))) {
            $trimmedAddress = trim($this->input('address'));
            $updates['address'] = $trimmedAddress === '' ? null : $trimmedAddress;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
