<?php

namespace App\Http\Requests\Catalog;

use App\Models\ProductVariant;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $variant = $this->route('variant');

        return $variant instanceof ProductVariant
            && $this->user()?->can('update', $variant) === true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if ($this->exists('reorder_level') && ($this->input('reorder_level') === null || $this->input('reorder_level') === '')) {
            $updates['reorder_level'] = '0';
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
            'unit_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'reorder_level' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null) {
                        return;
                    }

                    if (is_float($value) || is_bool($value) || is_array($value)) {
                        $fail(__('messages.quantity_invalid_format'));
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
