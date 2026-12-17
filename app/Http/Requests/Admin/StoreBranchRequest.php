<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageBranches() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('branches', 'name')->where('tenant_id', $this->user()?->tenant_id),
            ],
            'address' => ['nullable', 'string'],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone:all'],
            'receipt_header' => ['nullable', 'string'],
            'receipt_footer' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
