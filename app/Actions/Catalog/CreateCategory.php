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

class CreateCategory
{
    /**
     * Create a new category or sub-category inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): Category
    {
        Gate::forUser($actor)->authorize('create', Category::class);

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

        $parentId = isset($validated['parent_id']) ? (int) $validated['parent_id'] : null;

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated, $parentId): Category {
            return DB::transaction(function () use ($actor, $validated, $parentId): Category {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                if ($parentId !== null) {
                    $parentExists = Category::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->whereKey($parentId)
                        ->exists();

                    if (! $parentExists) {
                        throw ValidationException::withMessages([
                            'parent_id' => __('messages.invalid_parent_category_for_tenant'),
                        ]);
                    }
                }

                $duplicateExists = Category::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->when(
                        $parentId === null,
                        fn ($query) => $query->whereNull('parent_id'),
                        fn ($query) => $query->where('parent_id', $parentId),
                    )
                    ->whereRaw('lower(name) = lower(?)', [$validated['name']])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'name' => __('messages.duplicate_category_name'),
                    ]);
                }

                $category = new Category;
                $category->tenant_id = $actor->tenant_id;
                $category->parent_id = $parentId;
                $category->name = $validated['name'];
                $category->save();

                return $category->refresh();
            });
        });
    }
}
