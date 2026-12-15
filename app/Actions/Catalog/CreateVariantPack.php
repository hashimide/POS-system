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

class CreateVariantPack
{
    /**
     * Create a new sellable pack size for a product variant inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): VariantPack
    {
        Gate::forUser($actor)->authorize('create', VariantPack::class);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['barcode'] ?? null)) {
            $trimmedBarcode = trim($normalized['barcode']);
            $normalized['barcode'] = $trimmedBarcode === '' ? null : $trimmedBarcode;
        }

        if (is_string($normalized['is_active'] ?? null) && trim($normalized['is_active']) === '') {
            $normalized['is_active'] = null;
        }

        $validated = Validator::make($normalized, [
            'variant_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:128'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        $pricePaisa = $this->parsePricePaisa($input['price_paisa'] ?? null);
        $rawBaseQuantity = $input['base_quantity'] ?? null;

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated, $pricePaisa, $rawBaseQuantity): VariantPack {
            return DB::transaction(function () use ($actor, $validated, $pricePaisa, $rawBaseQuantity): VariantPack {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $variant = ProductVariant::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($validated['variant_id'])
                    ->first();

                if ($variant === null) {
                    throw ValidationException::withMessages([
                        'variant_id' => __('messages.invalid_variant_for_tenant'),
                    ]);
                }

                $unit = Unit::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($variant->unit_id)
                    ->firstOrFail();

                $baseQuantity = $this->normalizeBaseQuantity($rawBaseQuantity, $unit->allows_decimal);

                $duplicateName = VariantPack::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('variant_id', $variant->getKey())
                    ->whereRaw('lower(name) = lower(?)', [$validated['name']])
                    ->exists();

                if ($duplicateName) {
                    throw ValidationException::withMessages([
                        'name' => __('messages.duplicate_pack_name'),
                    ]);
                }

                $barcode = $validated['barcode'] ?? null;

                if ($barcode !== null) {
                    $duplicateBarcode = VariantPack::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->whereNotNull('barcode')
                        ->whereRaw('lower(barcode) = lower(?)', [$barcode])
                        ->exists();

                    if ($duplicateBarcode) {
                        throw ValidationException::withMessages([
                            'barcode' => __('messages.duplicate_barcode'),
                        ]);
                    }
                }

                $pack = new VariantPack;
                $pack->tenant_id = $actor->tenant_id;
                $pack->variant_id = $variant->getKey();
                $pack->name = $validated['name'];
                $pack->base_quantity = $baseQuantity;
                $pack->price_paisa = $pricePaisa;
                $pack->barcode = $barcode;
                $pack->is_active = (bool) ($validated['is_active'] ?? true);
                $pack->save();

                return $pack->refresh();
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
