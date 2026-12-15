<?php

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Quantity;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateProductVariant
{
    /**
     * Create a new stocked variant for a product inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): ProductVariant
    {
        Gate::forUser($actor)->authorize('create', ProductVariant::class);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['is_active'] ?? null) && trim($normalized['is_active']) === '') {
            $normalized['is_active'] = null;
        }

        $validated = Validator::make($normalized, [
            'product_id' => ['required', 'integer'],
            'unit_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        $rawReorderLevel = array_key_exists('reorder_level', $input) && $input['reorder_level'] !== null && $input['reorder_level'] !== ''
            ? $input['reorder_level']
            : 0;

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated, $rawReorderLevel): ProductVariant {
            return DB::transaction(function () use ($actor, $validated, $rawReorderLevel): ProductVariant {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $productExists = Product::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($validated['product_id'])
                    ->exists();

                if (! $productExists) {
                    throw ValidationException::withMessages([
                        'product_id' => __('messages.invalid_product_for_tenant'),
                    ]);
                }

                $unit = Unit::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($validated['unit_id'])
                    ->first();

                if ($unit === null) {
                    throw ValidationException::withMessages([
                        'unit_id' => __('messages.invalid_unit_for_tenant'),
                    ]);
                }

                $reorderLevel = $this->normalizeReorderLevel($rawReorderLevel, $unit->allows_decimal);

                $duplicateExists = ProductVariant::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('product_id', $validated['product_id'])
                    ->whereRaw('lower(name) = lower(?)', [$validated['name']])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'name' => __('messages.duplicate_variant_name'),
                    ]);
                }

                $variant = new ProductVariant;
                $variant->tenant_id = $actor->tenant_id;
                $variant->product_id = (int) $validated['product_id'];
                $variant->unit_id = $unit->getKey();
                $variant->name = $validated['name'];
                $variant->reorder_level = $reorderLevel;
                $variant->is_active = (bool) ($validated['is_active'] ?? true);
                $variant->save();

                return $variant->refresh();
            });
        });
    }

    private function normalizeReorderLevel(mixed $value, bool $allowsDecimal): string
    {
        try {
            $normalized = Quantity::normalize($value, allowsDecimal: true, allowZero: true);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'reorder_level' => __('messages.quantity_invalid_format'),
            ]);
        }

        if (! $allowsDecimal && Quantity::hasFraction($normalized)) {
            throw ValidationException::withMessages([
                'reorder_level' => __('messages.quantity_must_be_whole'),
            ]);
        }

        return $normalized;
    }
}
