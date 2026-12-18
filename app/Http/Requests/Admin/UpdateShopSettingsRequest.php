<?php

namespace App\Http\Requests\Admin;

use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

class UpdateShopSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageShopSettings() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'cashier_max_discount_percent' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_bool($value) || is_float($value)) {
                        $fail(__('messages.cashier_max_discount_invalid'));

                        return;
                    }

                    try {
                        Money::parsePercentToBps($value);
                    } catch (InvalidArgumentException) {
                        $fail(__('messages.cashier_max_discount_invalid'));
                    }
                },
            ],
        ];
    }

    public function discountBps(): int
    {
        return Money::parsePercentToBps($this->input('cashier_max_discount_percent'));
    }
}
