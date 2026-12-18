<?php

namespace App\Http\Requests\Stock;

use App\Models\GoodsReceipt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveGoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $receipt = $this->route('goodsReceipt');

        return $receipt instanceof GoodsReceipt
            ? Gate::allows('update', $receipt)
            : Gate::allows('create', GoodsReceipt::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer'],
            'vendor_id' => ['required', 'integer'],
            'vendor_invoice_no' => ['nullable', 'string', 'max:128'],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer'],
            'items.*.variant_pack_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,3})?$/'],
            'items.*.unit_cost' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,4})?$/'],
        ];
    }
}
