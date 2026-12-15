<?php

namespace App\Actions\Purchasing;

use App\Actions\DocumentCounters\NextDocumentNumber;
use App\Enums\DocumentCounterType;
use App\Enums\GoodsReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\ProductVariant;
use App\Models\Scopes\TenantScope;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\Cost;
use App\Support\Quantity;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PostGoodsReceipt
{
    public function __construct(
        private readonly NextDocumentNumber $nextDocumentNumber = new NextDocumentNumber,
    ) {}

    /**
     * Atomically post a draft goods receipt: update branch stock, recalculate weighted average cost,
     * append immutable ledger entries, and assign a gap-free per-branch GRN number.
     */
    public function execute(User $actor, GoodsReceipt $goodsReceipt): GoodsReceipt
    {
        Gate::forUser($actor)->authorize('post', $goodsReceipt);

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $goodsReceipt): GoodsReceipt {
            return DB::transaction(function () use ($actor, $goodsReceipt): GoodsReceipt {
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

                Gate::forUser($actor)->authorize('post', $locked);

                $branch = Branch::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($locked->branch_id)
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.invalid_branch_for_tenant'),
                    ]);
                }

                if (! $branch->is_active) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.branch_inactive'),
                    ]);
                }

                $vendor = Vendor::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($locked->vendor_id)
                    ->first();

                if ($vendor === null) {
                    throw ValidationException::withMessages([
                        'vendor_id' => __('messages.invalid_vendor_for_tenant'),
                    ]);
                }

                if (! $vendor->is_active) {
                    throw ValidationException::withMessages([
                        'vendor_id' => __('messages.vendor_inactive'),
                    ]);
                }

                $items = GoodsReceiptItem::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('goods_receipt_id', $locked->getKey())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($items->isEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => __('messages.goods_receipt_items_required'),
                    ]);
                }

                /** @var array<int, array{base_qty: string, total_cost: string}> $aggregated */
                $aggregated = [];

                foreach ($items as $index => $item) {
                    $variant = ProductVariant::withoutTenantScope()
                        ->with([
                            'product' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
                            'unit' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
                        ])
                        ->where('tenant_id', $actor->tenant_id)
                        ->whereKey($item->variant_id)
                        ->first();

                    if ($variant === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_id" => __('messages.invalid_variant_for_tenant'),
                        ]);
                    }

                    if (! $variant->product->track_stock) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_id" => __('messages.product_not_stock_tracked'),
                        ]);
                    }

                    if (! $variant->product->is_active) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_id" => __('messages.product_inactive'),
                        ]);
                    }

                    if (! $variant->is_active) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_id" => __('messages.variant_inactive'),
                        ]);
                    }

                    $pack = VariantPack::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->where('variant_id', $variant->getKey())
                        ->whereKey($item->variant_pack_id)
                        ->first();

                    if ($pack === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_pack_id" => __('messages.invalid_pack_for_variant'),
                        ]);
                    }

                    if (! $pack->is_active) {
                        throw ValidationException::withMessages([
                            "items.{$index}.variant_pack_id" => __('messages.pack_inactive'),
                        ]);
                    }

                    $lineQuantity = Quantity::normalize((string) $item->quantity, allowsDecimal: true, allowZero: false);

                    if (! $variant->unit->allows_decimal && Quantity::hasFraction($lineQuantity)) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => __('messages.quantity_must_be_whole'),
                        ]);
                    }

                    $baseQuantityPerPack = Quantity::normalize((string) $pack->base_quantity, allowsDecimal: true, allowZero: false);

                    try {
                        $lineBaseQuantity = Quantity::multiplyExact($lineQuantity, $baseQuantityPerPack);
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => __('messages.base_quantity_precision_exceeded'),
                        ]);
                    }

                    if (! $variant->unit->allows_decimal && Quantity::hasFraction($lineBaseQuantity)) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => __('messages.quantity_must_be_whole'),
                        ]);
                    }

                    $unitCost = Cost::normalize((string) $item->unit_cost);

                    try {
                        $lineTotalPaisa = Cost::lineTotalPaisa($lineQuantity, $unitCost);
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            "items.{$index}.unit_cost" => __('messages.line_total_overflow'),
                        ]);
                    }

                    if ((string) $item->base_quantity_per_pack !== $baseQuantityPerPack || (int) $item->line_total_paisa !== $lineTotalPaisa) {
                        $item->base_quantity_per_pack = $baseQuantityPerPack;
                        $item->line_total_paisa = $lineTotalPaisa;
                        $item->save();
                    }

                    $lineExactValue = Cost::multiplyExactValue($lineQuantity, $unitCost);
                    $variantId = (int) $variant->getKey();

                    if (! isset($aggregated[$variantId])) {
                        $aggregated[$variantId] = [
                            'base_qty' => $lineBaseQuantity,
                            'total_cost' => $lineExactValue,
                        ];
                    } else {
                        try {
                            $aggregated[$variantId]['base_qty'] = Quantity::add($aggregated[$variantId]['base_qty'], $lineBaseQuantity);
                        } catch (InvalidArgumentException) {
                            throw ValidationException::withMessages([
                                "items.{$index}.quantity" => __('messages.stock_quantity_overflow'),
                            ]);
                        }

                        $aggregated[$variantId]['total_cost'] = Cost::addExactValues(
                            $aggregated[$variantId]['total_cost'],
                            $lineExactValue
                        );
                    }
                }

                // Deterministic lock order: variant_id ASC.
                ksort($aggregated, SORT_NUMERIC);
                $variantIds = array_keys($aggregated);
                $now = now();

                foreach ($variantIds as $variantId) {
                    DB::table('branch_stock')->insertOrIgnore([
                        'tenant_id' => $actor->tenant_id,
                        'branch_id' => $locked->branch_id,
                        'variant_id' => $variantId,
                        'quantity' => '0.000',
                        'average_cost' => '0.0000',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $lockedStocks = BranchStock::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('branch_id', $locked->branch_id)
                    ->whereIn('variant_id', $variantIds)
                    ->orderBy('variant_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('variant_id');

                foreach ($aggregated as $variantId => $totals) {
                    /** @var BranchStock $stock */
                    $stock = $lockedStocks->get($variantId);
                    $existingQty = (string) $stock->quantity;
                    $existingAvg = (string) $stock->average_cost;

                    try {
                        $newQty = Quantity::add($existingQty, $totals['base_qty']);
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            'items' => __('messages.stock_quantity_overflow'),
                        ]);
                    }

                    try {
                        $newAvg = Cost::weightedAverage(
                            $existingQty,
                            $existingAvg,
                            $totals['base_qty'],
                            $totals['total_cost']
                        );
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            'items' => __('messages.average_cost_overflow'),
                        ]);
                    }

                    $stock->quantity = $newQty;
                    $stock->average_cost = $newAvg;
                    $stock->save();

                    $movement = new StockMovement;
                    $movement->tenant_id = $actor->tenant_id;
                    $movement->branch_id = $locked->branch_id;
                    $movement->variant_id = $variantId;
                    $movement->type = StockMovementType::Grn;
                    $movement->quantity = $totals['base_qty'];
                    $movement->reference_type = 'goods_receipt';
                    $movement->reference_id = $locked->getKey();
                    $movement->user_id = $actor->getKey();
                    $movement->note = null;
                    $movement->save();
                }

                $grnNo = $this->nextDocumentNumber->execute(
                    $actor->tenant_id,
                    (int) $locked->branch_id,
                    DocumentCounterType::Grn
                );

                $locked->status = GoodsReceiptStatus::Posted;
                $locked->grn_no = $grnNo;
                $locked->posted_by = $actor->getKey();
                $locked->posted_at = now();
                $locked->save();

                return $locked->refresh()->load('items');
            });
        });
    }
}
