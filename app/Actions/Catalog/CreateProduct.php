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

class CreateProduct
{
    private const string CODE_PREFIX = 'PRD-';

    /**
     * Create a new product inside the actor's tenant, auto-generating a code when omitted.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): Product
    {
        Gate::forUser($actor)->authorize('create', Product::class);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['name_ur'] ?? null)) {
            $trimmedUrdu = trim($normalized['name_ur']);
            $normalized['name_ur'] = $trimmedUrdu === '' ? null : $trimmedUrdu;
        }

        if (is_string($normalized['code'] ?? null)) {
            $trimmedCode = mb_strtoupper(trim($normalized['code']), 'UTF-8');
            $normalized['code'] = $trimmedCode === '' ? null : $trimmedCode;
        }

        foreach (['track_stock', 'is_active'] as $booleanKey) {
            if (is_string($normalized[$booleanKey] ?? null) && trim($normalized[$booleanKey]) === '') {
                $normalized[$booleanKey] = null;
            }
        }

        $validated = Validator::make($normalized, [
            'category_id' => ['required', 'integer'],
            'code' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'name_ur' => ['nullable', 'string', 'max:255'],
            'track_stock' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated): Product {
            return DB::transaction(function () use ($actor, $validated): Product {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $categoryExists = Category::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($validated['category_id'])
                    ->exists();

                if (! $categoryExists) {
                    throw ValidationException::withMessages([
                        'category_id' => __('messages.invalid_category_for_tenant'),
                    ]);
                }

                $code = $validated['code'] ?? null;

                if ($code !== null) {
                    $duplicateExists = Product::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->where('code', $code)
                        ->exists();

                    if ($duplicateExists) {
                        throw ValidationException::withMessages([
                            'code' => __('messages.duplicate_product_code'),
                        ]);
                    }
                } else {
                    $code = $this->generateNextCode($actor->tenant_id);
                }

                $product = new Product;
                $product->tenant_id = $actor->tenant_id;
                $product->category_id = (int) $validated['category_id'];
                $product->code = $code;
                $product->name = $validated['name'];
                $product->name_ur = $validated['name_ur'] ?? null;
                $product->track_stock = (bool) ($validated['track_stock'] ?? true);
                $product->is_active = (bool) ($validated['is_active'] ?? true);
                $product->save();

                return $product->refresh();
            });
        });
    }

    private function generateNextCode(int $tenantId): string
    {
        $highest = (int) (Product::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->whereRaw("code ~ '^PRD-[0-9]{1,18}$'")
            ->selectRaw('MAX(CASE WHEN CAST(substring(code FROM 5) AS bigint) <= 900000000000000000 THEN CAST(substring(code FROM 5) AS bigint) END) AS max_num')
            ->value('max_num') ?? 0);

        $next = $highest + 1;

        do {
            $candidate = sprintf('%s%04d', self::CODE_PREFIX, $next);
            $exists = Product::withoutTenantScope()
                ->where('tenant_id', $tenantId)
                ->where('code', $candidate)
                ->exists();

            if (! $exists) {
                return $candidate;
            }

            $next++;
        } while (true);
    }
}
