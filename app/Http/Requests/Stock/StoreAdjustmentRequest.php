<?php

namespace App\Http\Requests\Stock;

use App\Models\BranchStock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', BranchStock::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer'],
            'variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'string', 'regex:/^-?\d{1,9}(\.\d{1,3})?$/'],
            'note' => ['required', 'string', 'max:1000'],
        ];
    }
}
