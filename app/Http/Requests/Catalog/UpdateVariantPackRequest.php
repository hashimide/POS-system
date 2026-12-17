<?php

namespace App\Http\Requests\Catalog;

use App\Models\VariantPack;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

class UpdateVariantPackRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pack = $this->route('pack');

        return $pack instanceof VariantPack
            && $this->user()?->can('update', $pack) === true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('barcode'))) {
            $trimmedBarcode = trim($this->input('barcode'));
            $updates['barcode'] = $trimmedBarcode === '' ? null : $trimmedBarcode;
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
            'name' => ['required', 'string', 'max:255'],
            'base_quantity' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_float($value) || is_bool($value) || is_array($value)) {
                        $fail(__('messages.quantity_invalid_format'));
                    }
                },
            ],
            'price_pkr' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_float($value) || is_bool($value) || is_array($value)) {
                        $fail(__('messages.pack_price_invalid'));

                        return;
                    }

                    try {
                        $paisa = Money::parsePkrToPaisa($value);

                        if ($paisa < 0) {
                            $fail(__('messages.pack_price_invalid'));
                        }
                    } catch (InvalidArgumentException) {
                        $fail(__('messages.pack_price_invalid'));
                    }
                },
            ],
            'barcode' => ['nullable', 'string', 'max:128'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function pricePaisa(): int
    {
        return Money::parsePkrToPaisa($this->input('price_pkr'));
    }
}
