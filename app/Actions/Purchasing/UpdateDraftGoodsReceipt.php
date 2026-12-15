<?php

namespace App\Actions\Purchasing;

use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\ProductVariant;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\Cost;
use App\Support\Quantity;
use App\Support\TenantContext;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class UpdateDraftGoodsReceipt
{
    /**
     * Update a draft goods receipt's header and atomically replace its line items.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, GoodsReceipt $goodsReceipt, array $input): GoodsReceipt
    {
        Gate::forUser($actor)->authorize('update', $goodsReceipt);

        $normalized = $this->normalizeHeaderInput($input);

        $validated = Validator::make($normalized, [
            'branch_id' => ['required', 'integer'],
            'vendor_id' => ['required', 'integer'],
            'vendor_invoice_no' => ['nullable', 'string', 'max:128'],
            'received_on' => ['required', 'string'],
            'items' => ['required', 'array', 'min:1'],
        ], [
            'items.required' => __('messages.goods_receipt_items_required'),
            'items.array' => __('messages.goods_receipt_items_required'),
            'items.min' => __('messages.goods_receipt_items_required'),
        ])->validate();

        $receivedOn = $this->parseStrictDate($validated['received_on']);
        $rawItems = $input['items'];

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $goodsReceipt, $validated, $receivedOn, $rawItems): GoodsReceipt {
            return DB::transaction(function () use ($actor, $goodsReceipt, $validated, $receivedOn, $rawItems): GoodsReceipt {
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

                Gate::forUser($actor)->authorize('update', $locked);

                $branch = Branch::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey((int) $validated['branch_id'])
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.invalid_branch_for_tenant'),
                    ]);
                }

                Gate::forUser($actor)->authorize('create', [GoodsReceipt::class, $branch]);

                if (! $branch->is_active) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.branch_inactive'),
                    ]);
                }

                $vendor = Vendor::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey((int) $validated['vendor_id'])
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

                $preparedItems = $this->validateAndPrepareItems($actor->tenant_id, $rawItems);

                $locked->branch_id = $branch->getKey();
                $locked->vendor_id = $vendor->getKey();
                $locked->vendor_invoice_no = $validated['vendor_invoice_no'] ?? null;
                $locked->received_on = $receivedOn;
                $locked->save();

                GoodsReceiptItem::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('goods_receipt_id', $locked->getKey())
                    ->delete();

                foreach ($preparedItems as $prepared) {
                    $item = new GoodsReceiptItem;
                    $item->tenant_id = $actor->tenant_id;
                    $item->goods_receipt_id = $locked->getKey();
                    $item->variant_id = $prepared['variant_id'];
                    $item->variant_pack_id = $prepared['variant_pack_id'];
                    $item->quantity = $prepared['quantity'];
                    $item->base_quantity_per_pack = $prepared['base_quantity_per_pack'];
                    $item->unit_cost = $prepared['unit_cost'];
                    $item->line_total_paisa = $prepared['line_total_paisa'];
                    $item->save();
                }

                return $locked->refresh()->load('items');
            });
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalizeHeaderInput(array $input): array
    {
        $normalized = $input;

        if (is_string($normalized['vendor_invoice_no'] ?? null)) {
            $trimmed = trim($normalized['vendor_invoice_no']);
            $normalized['vendor_invoice_no'] = $trimmed === '' ? null : $trimmed;
        }

        if (($normalized['received_on'] ?? null) instanceof DateTimeInterface) {
            $normalized['received_on'] = $normalized['received_on']->format('Y-m-d');
        } elseif (is_string($normalized['received_on'] ?? null)) {
            $normalized['received_on'] = trim($normalized['received_on']);
        }

        return $normalized;
    }

    private function parseStrictDate(string $value): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                'received_on' => __('validation.date_format', ['attribute' => 'received on', 'format' => 'Y-m-d']),
            ]);
        }

        return $parsed->format('Y-m-d');
    }

    /**
     * @param  array<mixed>  $rawItems
     * @return list<array{variant_id: int, variant_pack_id: int, quantity: string, base_quantity_per_pack: string, unit_cost: string, line_total_paisa: int}>
     */
    private function validateAndPrepareItems(int $tenantId, array $rawItems): array
    {
        $prepared = [];

        foreach ($rawItems as $index => $rawItem) {
            if (! is_array($rawItem)) {
                throw ValidationException::withMessages([
                    "items.{$index}" => __('validation.array', ['attribute' => "items.{$index}"]),
                ]);
            }

            $itemValidated = Validator::make($rawItem, [
                'variant_id' => ['required', 'integer'],
                'variant_pack_id' => ['required', 'integer'],
            ])->validate();

            $variant = ProductVariant::withoutTenantScope()
                ->with([
                    'product' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
                    'unit' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
                ])
                ->where('tenant_id', $tenantId)
                ->whereKey((int) $itemValidated['variant_id'])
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
                ->where('tenant_id', $tenantId)
                ->where('variant_id', $variant->getKey())
                ->whereKey((int) $itemValidated['variant_pack_id'])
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

            $quantity = $this->normalizeLineQuantity(
                $rawItem['quantity'] ?? null,
                (bool) $variant->unit->allows_decimal,
                "items.{$index}.quantity"
            );

            $baseQuantityPerPack = Quantity::normalize((string) $pack->base_quantity, allowsDecimal: true, allowZero: false);

            try {
                $baseQuantity = Quantity::multiplyExact($quantity, $baseQuantityPerPack);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => __('messages.base_quantity_precision_exceeded'),
                ]);
            }

            if (! $variant->unit->allows_decimal && Quantity::hasFraction($baseQuantity)) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => __('messages.quantity_must_be_whole'),
                ]);
            }

            try {
                $unitCost = Cost::normalize($rawItem['unit_cost'] ?? null);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => __('messages.unit_cost_invalid'),
                ]);
            }

            try {
                $lineTotalPaisa = Cost::lineTotalPaisa($quantity, $unitCost);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => __('messages.line_total_overflow'),
                ]);
            }

            $prepared[] = [
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $pack->getKey(),
                'quantity' => $quantity,
                'base_quantity_per_pack' => $baseQuantityPerPack,
                'unit_cost' => $unitCost,
                'line_total_paisa' => $lineTotalPaisa,
            ];
        }

        return $prepared;
    }

    private function normalizeLineQuantity(mixed $value, bool $allowsDecimal, string $field): string
    {
        try {
            $normalized = Quantity::normalize($value, allowsDecimal: true, allowZero: true);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                $field => __('messages.quantity_invalid_format'),
            ]);
        }

        if ($normalized === '0.000') {
            throw ValidationException::withMessages([
                $field => __('messages.quantity_must_be_positive'),
            ]);
        }

        if (! $allowsDecimal && Quantity::hasFraction($normalized)) {
            throw ValidationException::withMessages([
                $field => __('messages.quantity_must_be_whole'),
            ]);
        }

        return $normalized;
    }
}
