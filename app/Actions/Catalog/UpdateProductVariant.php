<?php

namespace App\Actions\Catalog;

use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\Quantity;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class UpdateProductVariant
{
    /**
     * Update an existing product variant inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, ProductVariant $variant, array $input): ProductVariant
    {
        Gate::forUser($actor)->authorize('update', $variant);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['is_active'] ?? null) && trim($normalized['is_active']) === '') {
            $normalized['is_active'] = null;
        }

        $validated = Validator::make($normalized, [
            'unit_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $variant, $validated, $input): ProductVariant {
            return DB::transaction(function () use ($actor, $variant, $validated, $input): ProductVariant {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $freshVariant = ProductVariant::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($variant->getKey())
                    ->firstOrFail();

                $unit = Unit::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($validated['unit_id'])
                    ->first();

                if ($unit === null) {
                    throw ValidationException::withMessages([
                        'unit_id' => __('messages.invalid_unit_for_tenant'),
                    ]);
                }

                $rawReorderLevel = array_key_exists('reorder_level', $input) && $input['reorder_level'] !== null
                    ? $input['reorder_level']
                    : $freshVariant->reorder_level;

                $reorderLevel = $this->normalizeReorderLevel($rawReorderLevel, $unit->allows_decimal);

                if (! $unit->allows_decimal) {
                    $hasFractionalPack = VariantPack::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->where('variant_id', $freshVariant->getKey())
                        ->whereRaw('base_quantity <> trunc(base_quantity)')
                        ->exists();

                    if ($hasFractionalPack) {
                        throw ValidationException::withMessages([
                            'unit_id' => __('messages.unit_has_fractional_quantities'),
                        ]);
                    }
                }

                $duplicateExists = ProductVariant::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('product_id', $freshVariant->product_id)
                    ->whereKeyNot($freshVariant->getKey())
                    ->whereRaw('lower(name) = lower(?)', [$validated['name']])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'name' => __('messages.duplicate_variant_name'),
                    ]);
                }

                $freshVariant->unit_id = $unit->getKey();
                $freshVariant->name = $validated['name'];
                $freshVariant->reorder_level = $reorderLevel;

                if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
                    $freshVariant->is_active = (bool) $validated['is_active'];
                }

                $freshVariant->save();

                return $freshVariant->refresh();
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
