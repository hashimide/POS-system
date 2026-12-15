<?php

namespace App\Actions\Stock;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\ProductVariant;
use App\Models\Scopes\TenantScope;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Quantity;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AdjustStock
{
    /**
     * Atomically adjust branch stock quantity in base units, preserve average_cost,
     * block negative balances, and append an immutable adjustment StockMovement with mandatory note.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): StockMovement
    {
        Gate::forUser($actor)->authorize('viewAny', BranchStock::class);

        $normalized = $input;

        if (is_string($normalized['note'] ?? null)) {
            $normalized['note'] = trim($normalized['note']);
        }

        $validated = Validator::make($normalized, [
            'branch_id' => ['required', 'integer'],
            'variant_id' => ['required', 'integer'],
            'note' => ['required', 'string', 'min:1'],
        ], [
            'note.required' => __('messages.adjustment_note_required'),
            'note.string' => __('messages.adjustment_note_required'),
            'note.min' => __('messages.adjustment_note_required'),
        ])->validate();

        $rawQuantity = $input['quantity'] ?? null;

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated, $rawQuantity): StockMovement {
            return DB::transaction(function () use ($actor, $validated, $rawQuantity): StockMovement {
                $branch = Branch::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey((int) $validated['branch_id'])
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.invalid_branch_for_tenant'),
                    ]);
                }

                Gate::forUser($actor)->authorize('adjust', [BranchStock::class, $branch]);

                if (! $branch->is_active) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.branch_inactive'),
                    ]);
                }

                $variant = ProductVariant::withoutTenantScope()
                    ->with([
                        'product' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
                        'unit' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
                    ])
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey((int) $validated['variant_id'])
                    ->first();

                if ($variant === null) {
                    throw ValidationException::withMessages([
                        'variant_id' => __('messages.invalid_variant_for_tenant'),
                    ]);
                }

                if (! $variant->product->track_stock) {
                    throw ValidationException::withMessages([
                        'variant_id' => __('messages.product_not_stock_tracked'),
                    ]);
                }

                $signedQuantity = $this->normalizeSignedQuantity(
                    $rawQuantity,
                    (bool) $variant->unit->allows_decimal
                );

                $isPositive = Quantity::compare($signedQuantity, '0.000') > 0;

                if ($isPositive) {
                    $now = now();

                    DB::table('branch_stock')->insertOrIgnore([
                        'tenant_id' => $actor->tenant_id,
                        'branch_id' => $branch->getKey(),
                        'variant_id' => $variant->getKey(),
                        'quantity' => '0.000',
                        'average_cost' => '0.0000',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $stock = BranchStock::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->where('branch_id', $branch->getKey())
                        ->where('variant_id', $variant->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    try {
                        $newQuantity = Quantity::add((string) $stock->quantity, $signedQuantity);
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            'quantity' => __('messages.stock_quantity_overflow'),
                        ]);
                    }
                } else {
                    $stock = BranchStock::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->where('branch_id', $branch->getKey())
                        ->where('variant_id', $variant->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($stock === null) {
                        throw ValidationException::withMessages([
                            'quantity' => __('messages.insufficient_stock'),
                        ]);
                    }

                    try {
                        $newQuantity = Quantity::add((string) $stock->quantity, $signedQuantity, allowNegative: false);
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            'quantity' => __('messages.insufficient_stock'),
                        ]);
                    }
                }

                $stock->quantity = $newQuantity;
                $stock->save();

                $movement = new StockMovement;
                $movement->tenant_id = $actor->tenant_id;
                $movement->branch_id = $branch->getKey();
                $movement->variant_id = $variant->getKey();
                $movement->type = StockMovementType::Adjustment;
                $movement->quantity = $signedQuantity;
                $movement->reference_type = null;
                $movement->reference_id = null;
                $movement->user_id = $actor->getKey();
                $movement->note = $validated['note'];
                $movement->save();

                return $movement->refresh();
            });
        });
    }

    private function normalizeSignedQuantity(mixed $value, bool $allowsDecimal): string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_string($value)) {
            $raw = trim($value);
        } else {
            throw ValidationException::withMessages([
                'quantity' => __('messages.quantity_signed_invalid_format'),
            ]);
        }

        if ($raw === '' || ! preg_match('/^([+-])?(\d+)(?:\.(\d+))?$/', $raw, $matches)) {
            throw ValidationException::withMessages([
                'quantity' => __('messages.quantity_signed_invalid_format'),
            ]);
        }

        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fractionRaw = $matches[3] ?? '';

        if (strlen($whole) > Quantity::MAX_WHOLE_DIGITS || strlen($fractionRaw) > Quantity::SCALE) {
            throw ValidationException::withMessages([
                'quantity' => __('messages.quantity_signed_invalid_format'),
            ]);
        }

        $fraction = str_pad($fractionRaw, Quantity::SCALE, '0');

        if ($whole === '0' && $fraction === '000') {
            throw ValidationException::withMessages([
                'quantity' => __('messages.quantity_must_be_nonzero'),
            ]);
        }

        if (! $allowsDecimal && $fraction !== '000') {
            throw ValidationException::withMessages([
                'quantity' => __('messages.quantity_must_be_whole'),
            ]);
        }

        try {
            return Quantity::normalizeSigned($raw, $allowsDecimal);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'quantity' => __('messages.quantity_signed_invalid_format'),
            ]);
        }
    }
}
