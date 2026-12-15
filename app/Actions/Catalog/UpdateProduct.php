<?php

namespace App\Actions\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateProduct
{
    /**
     * Update an existing product inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Product $product, array $input): Product
    {
        Gate::forUser($actor)->authorize('update', $product);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (array_key_exists('name_ur', $normalized) && is_string($normalized['name_ur'])) {
            $trimmedUrdu = trim($normalized['name_ur']);
            $normalized['name_ur'] = $trimmedUrdu === '' ? null : $trimmedUrdu;
        }

        if (is_string($normalized['code'] ?? null)) {
            $normalized['code'] = mb_strtoupper(trim($normalized['code']), 'UTF-8');
        }

        foreach (['track_stock', 'is_active'] as $booleanKey) {
            if (is_string($normalized[$booleanKey] ?? null) && trim($normalized[$booleanKey]) === '') {
                $normalized[$booleanKey] = null;
            }
        }

        $validated = Validator::make($normalized, [
            'category_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'name_ur' => ['nullable', 'string', 'max:255'],
            'track_stock' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $product, $validated, $normalized): Product {
            return DB::transaction(function () use ($actor, $product, $validated, $normalized): Product {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $freshProduct = Product::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($product->getKey())
                    ->firstOrFail();

                $categoryExists = Category::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($validated['category_id'])
                    ->exists();

                if (! $categoryExists) {
                    throw ValidationException::withMessages([
                        'category_id' => __('messages.invalid_category_for_tenant'),
                    ]);
                }

                $duplicateExists = Product::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKeyNot($freshProduct->getKey())
                    ->where('code', $validated['code'])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'code' => __('messages.duplicate_product_code'),
                    ]);
                }

                $freshProduct->category_id = (int) $validated['category_id'];
                $freshProduct->code = $validated['code'];
                $freshProduct->name = $validated['name'];

                if (array_key_exists('name_ur', $normalized)) {
                    $freshProduct->name_ur = $validated['name_ur'];
                }

                if (array_key_exists('track_stock', $validated) && $validated['track_stock'] !== null) {
                    $freshProduct->track_stock = (bool) $validated['track_stock'];
                }

                if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
                    $freshProduct->is_active = (bool) $validated['is_active'];
                }

                $freshProduct->save();

                return $freshProduct->refresh();
            });
        });
    }
}
