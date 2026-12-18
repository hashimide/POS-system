<?php

namespace App\Http\Requests\Pos;

use App\Enums\PaymentMethod;
use App\Models\Sale;
use App\Support\Money;
use App\Support\Quantity;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class CompleteSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Sale::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('idempotency_key'))) {
            $this->merge([
                'idempotency_key' => trim($this->input('idempotency_key')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shift_id' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_bool($value) || is_float($value) || is_array($value)) {
                        $fail(__('validation.integer', ['attribute' => $attribute]));
                    }
                },
                'integer',
                'min:1',
            ],
            'idempotency_key' => ['required', 'string', 'min:1', 'max:128'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_pack_id' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_bool($value) || is_float($value) || is_array($value)) {
                        $fail(__('validation.integer', ['attribute' => $attribute]));
                    }
                },
                'integer',
                'min:1',
            ],
            'items.*.quantity' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_float($value) || is_bool($value) || is_array($value)) {
                        $fail(__('messages.quantity_invalid_format'));

                        return;
                    }

                    try {
                        $normalized = Quantity::normalize($value, allowsDecimal: true, allowZero: true);

                        if ($normalized === '0.000') {
                            $fail(__('messages.quantity_must_be_positive'));
                        }
                    } catch (InvalidArgumentException) {
                        $fail(__('messages.quantity_invalid_format'));
                    }
                },
            ],
            'items.*.discount_pkr' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (is_float($value) || is_bool($value) || is_array($value)) {
                        $fail(__('messages.pkr_amount_invalid'));

                        return;
                    }

                    try {
                        $paisa = Money::parsePkrToPaisa($value);

                        if ($paisa < 0) {
                            $fail(__('messages.pkr_amount_invalid'));
                        }
                    } catch (InvalidArgumentException) {
                        $fail(__('messages.pkr_amount_invalid'));
                    }
                },
            ],
            'payment' => ['required', 'array'],
            'payment.method' => ['required', 'string', Rule::in([PaymentMethod::Cash->value])],
            'payment.tendered_pkr' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_float($value) || is_bool($value) || is_array($value)) {
                        $fail(__('messages.pkr_amount_invalid'));

                        return;
                    }

                    try {
                        $paisa = Money::parsePkrToPaisa($value);

                        if ($paisa < 0) {
                            $fail(__('messages.pkr_amount_invalid'));
                        }
                    } catch (InvalidArgumentException) {
                        $fail(__('messages.pkr_amount_invalid'));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'idempotency_key.required' => __('messages.idempotency_key_required'),
            'idempotency_key.min' => __('messages.idempotency_key_required'),
            'items.required' => __('messages.sale_items_required'),
            'items.min' => __('messages.sale_items_required'),
        ];
    }

    /**
     * @return array{shift_id: int, idempotency_key: string, items: list<array{variant_pack_id: int, quantity: string, discount_paisa: int}>, payment: array{method: string, tendered_paisa: int}}
     */
    public function toActionPayload(): array
    {
        /** @var list<array<string, mixed>> $rawItems */
        $rawItems = $this->validated('items');
        $items = [];

        foreach ($rawItems as $item) {
            $rawDiscount = $item['discount_pkr'] ?? '0';
            $discountPaisa = ($rawDiscount === null || $rawDiscount === '')
                ? 0
                : Money::parsePkrToPaisa($rawDiscount);

            $items[] = [
                'variant_pack_id' => (int) $item['variant_pack_id'],
                'quantity' => Quantity::normalize($item['quantity'], allowsDecimal: true, allowZero: false),
                'discount_paisa' => $discountPaisa,
            ];
        }

        return [
            'shift_id' => (int) $this->validated('shift_id'),
            'idempotency_key' => (string) $this->validated('idempotency_key'),
            'items' => $items,
            'payment' => [
                'method' => (string) $this->validated('payment.method'),
                'tendered_paisa' => Money::parsePkrToPaisa($this->validated('payment.tendered_pkr')),
            ],
        ];
    }
}
