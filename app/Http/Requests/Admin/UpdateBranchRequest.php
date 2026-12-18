<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $branch = $this->route('branch');

        return $branch instanceof Branch
            && $this->user()?->can('update', $branch) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Branch $branch */
        $branch = $this->route('branch');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('branches', 'name')
                    ->where('tenant_id', $this->user()?->tenant_id)
                    ->ignore($branch->getKey()),
            ],
            'address' => ['nullable', 'string'],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone:all'],
            'receipt_header' => ['nullable', 'string'],
            'receipt_footer' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
