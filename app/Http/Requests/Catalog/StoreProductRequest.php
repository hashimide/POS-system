<?php

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) === true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('name_ur'))) {
            $trimmed = trim($this->input('name_ur'));
            $updates['name_ur'] = $trimmed === '' ? null : $trimmed;
        }

        if (is_string($this->input('code'))) {
            $trimmedCode = mb_strtoupper(trim($this->input('code')), 'UTF-8');
            $updates['code'] = $trimmedCode === '' ? null : $trimmedCode;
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
            'category_id' => ['required', 'integer'],
            'code' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'name_ur' => ['nullable', 'string', 'max:255'],
            'track_stock' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
