<?php

namespace App\Http\Requests\Pos;

use App\Enums\CashMovementDirection;
use App\Models\Shift;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class StoreCashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $shift = $this->route('shift');

        return $shift instanceof Shift && Gate::allows('view', $shift);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge([
                'reason' => trim($this->input('reason')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', 'string', Rule::in(array_column(CashMovementDirection::cases(), 'value'))],
            'amount_pkr' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_float($value) || is_bool($value) || is_array($value)) {
                        $fail(__('messages.pkr_positive_amount_invalid'));

                        return;
                    }

                    try {
                        $paisa = Money::parsePkrToPaisa($value);

                        if ($paisa <= 0) {
                            $fail(__('messages.pkr_positive_amount_invalid'));
                        }
                    } catch (InvalidArgumentException) {
                        $fail(__('messages.pkr_positive_amount_invalid'));
                    }
                },
            ],
            'reason' => ['required', 'string', 'min:1', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('messages.cash_movement_reason_required'),
            'reason.min' => __('messages.cash_movement_reason_required'),
        ];
    }

    public function amountPaisa(): int
    {
        return Money::parsePkrToPaisa($this->input('amount_pkr'));
    }
}
