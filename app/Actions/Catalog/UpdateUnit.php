<?php

namespace App\Actions\Catalog;

use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateUnit
{
    /**
     * Update an existing unit of measure inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Unit $unit, array $input): Unit
    {
        Gate::forUser($actor)->authorize('update', $unit);

        $normalized = $input;

        if (is_string($normalized['code'] ?? null)) {
            $normalized['code'] = mb_strtolower(trim($normalized['code']), 'UTF-8');
        }

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['allows_decimal'] ?? null) && trim($normalized['allows_decimal']) === '') {
            $normalized['allows_decimal'] = null;
        }

        $validated = Validator::make($normalized, [
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:100'],
            'allows_decimal' => ['nullable', 'boolean'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $unit, $validated): Unit {
            return DB::transaction(function () use ($actor, $unit, $validated): Unit {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $freshUnit = Unit::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($unit->getKey())
                    ->firstOrFail();

                $duplicateExists = Unit::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKeyNot($freshUnit->getKey())
                    ->where('code', $validated['code'])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'code' => __('messages.duplicate_unit_code'),
                    ]);
                }

                $targetAllowsDecimal = array_key_exists('allows_decimal', $validated) && $validated['allows_decimal'] !== null
                    ? (bool) $validated['allows_decimal']
                    : $freshUnit->allows_decimal;

                if ($freshUnit->allows_decimal && ! $targetAllowsDecimal) {
                    $hasFractionalVariant = ProductVariant::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->where('unit_id', $freshUnit->getKey())
                        ->whereRaw('reorder_level <> trunc(reorder_level)')
                        ->exists();

                    $hasFractionalPack = VariantPack::withoutTenantScope()
                        ->where('variant_packs.tenant_id', $actor->tenant_id)
                        ->join('product_variants', function ($join): void {
                            $join->on('product_variants.id', '=', 'variant_packs.variant_id')
                                ->on('product_variants.tenant_id', '=', 'variant_packs.tenant_id');
                        })
                        ->where('product_variants.unit_id', $freshUnit->getKey())
                        ->whereRaw('variant_packs.base_quantity <> trunc(variant_packs.base_quantity)')
                        ->exists();

                    if ($hasFractionalVariant || $hasFractionalPack) {
                        throw ValidationException::withMessages([
                            'allows_decimal' => __('messages.unit_has_fractional_quantities'),
                        ]);
                    }
                }

                $freshUnit->code = $validated['code'];
                $freshUnit->name = $validated['name'];
                $freshUnit->allows_decimal = $targetAllowsDecimal;
                $freshUnit->save();

                return $freshUnit->refresh();
            });
        });
    }
}
