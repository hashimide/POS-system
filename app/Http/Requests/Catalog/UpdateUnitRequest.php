<?php

namespace App\Http\Requests\Catalog;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $unit = $this->route('unit');

        return $unit instanceof Unit
            && $this->user()?->can('update', $unit) === true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('code'))) {
            $updates['code'] = mb_strtolower(trim($this->input('code')), 'UTF-8');
        }

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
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
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:100'],
            'allows_decimal' => ['nullable', 'boolean'],
        ];
    }
}
