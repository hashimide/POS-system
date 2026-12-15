<?php

namespace App\Actions\Catalog;

use App\Models\Category;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateCategory
{
    /**
     * Update an existing category inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Category $category, array $input): Category
    {
        Gate::forUser($actor)->authorize('update', $category);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['parent_id'] ?? null) && trim($normalized['parent_id']) === '') {
            $normalized['parent_id'] = null;
        }

        $validated = Validator::make($normalized, [
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $category, $validated): Category {
            return DB::transaction(function () use ($actor, $category, $validated): Category {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $freshCategory = Category::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($category->getKey())
                    ->firstOrFail();

                $targetParentId = array_key_exists('parent_id', $validated)
                    ? ($validated['parent_id'] === null ? null : (int) $validated['parent_id'])
                    : $freshCategory->parent_id;

                if ($targetParentId !== null) {
                    $categoryId = (int) $freshCategory->getKey();

                    if ($targetParentId === $categoryId) {
                        throw ValidationException::withMessages([
                            'parent_id' => __('messages.category_parent_cycle'),
                        ]);
                    }

                    $parentMap = Category::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->pluck('parent_id', 'id');

                    if (! $parentMap->has($targetParentId)) {
                        throw ValidationException::withMessages([
                            'parent_id' => __('messages.invalid_parent_category_for_tenant'),
                        ]);
                    }

                    $cursor = $targetParentId;
                    $visited = [];

                    while ($cursor !== null) {
                        if ($cursor === $categoryId) {
                            throw ValidationException::withMessages([
                                'parent_id' => __('messages.category_parent_cycle'),
                            ]);
                        }

                        if (isset($visited[$cursor])) {
                            break;
                        }

                        $visited[$cursor] = true;
                        $nextParent = $parentMap->get($cursor);
                        $cursor = $nextParent === null ? null : (int) $nextParent;
                    }
                }

                $duplicateExists = Category::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKeyNot($freshCategory->getKey())
                    ->when(
                        $targetParentId === null,
                        fn ($query) => $query->whereNull('parent_id'),
                        fn ($query) => $query->where('parent_id', $targetParentId),
                    )
                    ->whereRaw('lower(name) = lower(?)', [$validated['name']])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'name' => __('messages.duplicate_category_name'),
                    ]);
                }

                $freshCategory->name = $validated['name'];
                $freshCategory->parent_id = $targetParentId;
                $freshCategory->save();

                return $freshCategory->refresh();
            });
        });
    }
}
