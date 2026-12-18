<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->route('staff');

        return $staff instanceof User
            && $this->user()?->can('update', $staff) === true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('email'))) {
            $updates['email'] = Str::lower(trim($this->input('email')));
        }

        if ($this->input('branch_id') === '' || $this->input('branch_id') === 'none') {
            $updates['branch_id'] = null;
        }

        if ($this->input('password') === '') {
            $updates['password'] = null;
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(UserRole::class)],
            'branch_id' => ['nullable', 'integer'],
            'password' => ['nullable', 'string', Password::defaults()],
        ];
    }
}
