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

class UpdateVariantPack
{
    /**
     * Update an existing sellable pack size inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, VariantPack $pack, array $input): VariantPack
    {
        Gate::forUser($actor)->authorize('update', $pack);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (array_key_exists('barcode', $normalized) && is_string($normalized['barcode'])) {
            $trimmedBarcode = trim($normalized['barcode']);
            $normalized['barcode'] = $trimmedBarcode === '' ? null : $trimmedBarcode;
        }

        if (is_string($normalized['is_active'] ?? null) && trim($normalized['is_active']) === '') {
            $normalized['is_active'] = null;
        }

        $validated = Validator::make($normalized, [
            'name' => ['required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:128'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        $pricePaisa = $this->parsePricePaisa($input['price_paisa'] ?? null);
        $rawBaseQuantity = $input['base_quantity'] ?? null;

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $pack, $validated, $normalized, $pricePaisa, $rawBaseQuantity): VariantPack {
            return DB::transaction(function () use ($actor, $pack, $validated, $normalized, $pricePaisa, $rawBaseQuantity): VariantPack {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $freshPack = VariantPack::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($pack->getKey())
                    ->firstOrFail();

                $variant = ProductVariant::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($freshPack->variant_id)
                    ->firstOrFail();

                $unit = Unit::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($variant->unit_id)
                    ->firstOrFail();

                $baseQuantity = $this->normalizeBaseQuantity($rawBaseQuantity, $unit->allows_decimal);

                $duplicateName = VariantPack::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('variant_id', $freshPack->variant_id)
                    ->whereKeyNot($freshPack->getKey())
                    ->whereRaw('lower(name) = lower(?)', [$validated['name']])
                    ->exists();

                if ($duplicateName) {
                    throw ValidationException::withMessages([
                        'name' => __('messages.duplicate_pack_name'),
                    ]);
                }

                $targetBarcode = array_key_exists('barcode', $normalized)
                    ? ($validated['barcode'] ?? null)
                    : $freshPack->barcode;

                if ($targetBarcode !== null) {
                    $duplicateBarcode = VariantPack::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->whereKeyNot($freshPack->getKey())
                        ->whereNotNull('barcode')
                        ->whereRaw('lower(barcode) = lower(?)', [$targetBarcode])
                        ->exists();

                    if ($duplicateBarcode) {
                        throw ValidationException::withMessages([
                            'barcode' => __('messages.duplicate_barcode'),
                        ]);
                    }
                }

                $freshPack->name = $validated['name'];
                $freshPack->base_quantity = $baseQuantity;
                $freshPack->price_paisa = $pricePaisa;
                $freshPack->barcode = $targetBarcode;

                if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
                    $freshPack->is_active = (bool) $validated['is_active'];
                }

                $freshPack->save();

                return $freshPack->refresh();
            });
        });
    }

    private function parsePricePaisa(mixed $value): int
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw ValidationException::withMessages([
                    'price_paisa' => __('messages.price_paisa_invalid'),
                ]);
            }

            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if (preg_match('/^\d+$/', $trimmed)) {
                $digits = ltrim($trimmed, '0');
                $digits = $digits === '' ? '0' : $digits;
                $max = (string) PHP_INT_MAX;

                if (strlen($digits) < strlen($max) || (strlen($digits) === strlen($max) && strcmp($digits, $max) <= 0)) {
                    return (int) $digits;
                }
            }
        }

        throw ValidationException::withMessages([
            'price_paisa' => __('messages.price_paisa_invalid'),
        ]);
    }

    private function normalizeBaseQuantity(mixed $value, bool $allowsDecimal): string
    {
        try {
            $normalized = Quantity::normalize($value, allowsDecimal: true, allowZero: true);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'base_quantity' => __('messages.quantity_invalid_format'),
            ]);
        }

        if ($normalized === '0.000') {
            throw ValidationException::withMessages([
                'base_quantity' => __('messages.quantity_must_be_positive'),
            ]);
        }

        if (! $allowsDecimal && Quantity::hasFraction($normalized)) {
            throw ValidationException::withMessages([
                'base_quantity' => __('messages.quantity_must_be_whole'),
            ]);
        }

        return $normalized;
    }
}
