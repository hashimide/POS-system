<?php

namespace App\Http\Requests\Pos;

use App\Models\Shift;
use App\Models\User;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class OpenShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Shift::class);
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        /** @var User|null $actor */
        $actor = $this->user();

        if ($actor !== null && ! $actor->isOwner()) {
            $updates['branch_id'] = $actor->branch_id;
        }

        if (is_string($this->input('note'))) {
            $trimmed = trim($this->input('note'));
            $updates['note'] = $trimmed === '' ? null : $trimmed;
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
            'branch_id' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_bool($value) || is_float($value)) {
                        $fail(__('validation.integer', ['attribute' => $attribute]));
                    }
                },
                'integer',
                'min:1',
            ],
            'opening_cash_pkr' => [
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

    public function openingCashPaisa(): int
    {
        return Money::parsePkrToPaisa($this->input('opening_cash_pkr'));
    }
}
