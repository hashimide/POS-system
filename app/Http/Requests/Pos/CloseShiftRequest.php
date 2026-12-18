<?php

namespace App\Http\Requests\Pos;

use App\Models\Shift;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $shift = $this->route('shift');

        return $shift instanceof Shift && Gate::allows('view', $shift);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $trimmed = trim($this->input('note'));
            $this->merge([
                'note' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'counted_cash_pkr' => [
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
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function countedCashPaisa(): int
    {
        return Money::parsePkrToPaisa($this->input('counted_cash_pkr'));
    }
}
