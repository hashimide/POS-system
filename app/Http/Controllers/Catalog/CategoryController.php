<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateCategory;
use App\Actions\Catalog\UpdateCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreCategoryRequest;
use App\Http\Requests\Catalog\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\User;
use App\Support\CategoryTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        Gate::forUser($actor)->authorize('viewAny', Category::class);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $allCategories = Category::query()
            ->withCount(['children', 'products'])
            ->get();

        $tree = CategoryTree::build($allCategories);

        $filteredCategories = $tree;

        if ($search !== '') {
            $pattern = CategoryTree::escapeIlike($search);
            $matchedIds = Category::query()
                ->where(function (Builder $builder) use ($pattern): void {
                    $builder->whereRaw("name ILIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereHas('parent', function (Builder $parentQuery) use ($pattern): void {
                            $parentQuery->whereRaw("name ILIKE ? ESCAPE '\\'", [$pattern]);
                        });
                })
                ->pluck('id')
                ->all();

            $matchedLookup = array_flip($matchedIds);
            $filteredCategories = array_values(array_filter(
                $tree,
                static fn (array $row): bool => isset($matchedLookup[$row['id']]),
            ));
        }

        $parentOptions = array_map(
            static fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'parent_id' => $row['parent_id'],
                'path_label' => $row['path_label'],
            ],
            $tree,
        );

        return Inertia::render('catalog/categories/index', [
            'categories' => $filteredCategories,
            'parentOptions' => $parentOptions,
            'filters' => [
                'search' => $search,
            ],
            'canManage' => $actor->canManageCatalog(),
        ]);
    }

    public function store(StoreCategoryRequest $request, CreateCategory $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateCategoryName($exception);
        }

        return to_route('catalog.categories.index')
            ->with('success', __('messages.category_created'));
    }

    public function update(UpdateCategoryRequest $request, Category $category, UpdateCategory $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $category, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateCategoryName($exception);
        }

        return to_route('catalog.categories.index')
            ->with('success', __('messages.category_updated'));
    }

    private function rethrowDuplicateCategoryName(UniqueConstraintViolationException $exception): never
    {
        $message = $exception->getMessage();

        if (
            str_contains($message, 'categories_tenant_root_lower_name_unique')
            || str_contains($message, 'categories_tenant_parent_lower_name_unique')
        ) {
            throw ValidationException::withMessages([
                'name' => __('messages.duplicate_category_name'),
            ]);
        }

        throw $exception;
    }
}
