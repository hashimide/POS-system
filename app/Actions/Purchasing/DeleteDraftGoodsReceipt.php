<?php

namespace App\Actions\Purchasing;

use App\Models\GoodsReceipt;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeleteDraftGoodsReceipt
{
    /**
     * Delete an unposted draft goods receipt without consuming document counters.
     */
    public function execute(User $actor, GoodsReceipt $goodsReceipt): void
    {
        Gate::forUser($actor)->authorize('delete', $goodsReceipt);

        app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $goodsReceipt): void {
            DB::transaction(function () use ($actor, $goodsReceipt): void {
                $locked = GoodsReceipt::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($goodsReceipt->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->isDraft()) {
                    throw ValidationException::withMessages([
                        'status' => __('messages.goods_receipt_not_draft'),
                    ]);
                }

                Gate::forUser($actor)->authorize('delete', $locked);

                $locked->delete();
            });
        });
    }
}
