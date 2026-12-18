<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\UpdateProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\CategoryTree;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        Gate::forUser($actor)->authorize('viewAny', Product::class);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $categoryIdParam = $request->query('category_id');
        $categoryId = is_string($categoryIdParam) && ctype_digit($categoryIdParam) && (int) $categoryIdParam > 0
            ? (int) $categoryIdParam
            : null;
        $status = in_array($request->query('status'), ['active', 'inactive'], true)
            ? (string) $request->query('status')
            : 'all';

        $packsCountSubquery = DB::table('variant_packs')
            ->join('product_variants', function ($join): void {
                $join->on('product_variants.id', '=', 'variant_packs.variant_id')
                    ->on('product_variants.tenant_id', '=', 'variant_packs.tenant_id');
            })
            ->whereColumn('product_variants.product_id', 'products.id')
            ->whereColumn('product_variants.tenant_id', 'products.tenant_id')
            ->selectRaw('COUNT(*)');

        $query = Product::query()
            ->select('products.*')
            ->selectSub($packsCountSubquery, 'packs_count')
            ->with('category:id,name')
            ->withCount('variants')
            ->orderBy('name')
            ->orderBy('id');

        if ($search !== '') {
            $pattern = CategoryTree::escapeIlike($search);
            $query->where(function (Builder $builder) use ($pattern): void {
                $builder->whereRaw("products.code ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("products.name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("products.name_ur ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereHas('variants.packs', function (Builder $packQuery) use ($pattern): void {
                        $packQuery->whereNotNull('barcode')
                            ->whereRaw("barcode ILIKE ? ESCAPE '\\'", [$pattern]);
                    });
            });
        }

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $paginator = $query->paginate(25)->withQueryString();

        $categories = array_map(
            static fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'parent_id' => $row['parent_id'],
                'path_label' => $row['path_label'],
            ],
            CategoryTree::build(Category::query()->get()),
        );

        return Inertia::render('catalog/products/index', [
            'products' => [
                'data' => collect($paginator->items())->map(static fn (Product $product): array => [
                    'id' => $product->id,
                    'code' => $product->code,
                    'name' => $product->name,
                    'name_ur' => $product->name_ur,
                    'category_id' => $product->category_id,
                    'category_name' => $product->category?->name ?? '',
                    'track_stock' => (bool) $product->track_stock,
                    'is_active' => (bool) $product->is_active,
                    'variants_count' => (int) ($product->variants_count ?? 0),
                    'packs_count' => (int) ($product->packs_count ?? 0),
                ])->values()->all(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'next_page_url' => $paginator->nextPageUrl(),
            ],
            'categories' => $categories,
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId !== null ? (string) $categoryId : '',
                'status' => $status,
            ],
            'canManage' => $actor->canManageCatalog(),
        ]);
    }

    public function store(StoreProductRequest $request, CreateProduct $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $product = $action->execute($actor, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateProductCode($exception);
        }

        return to_route('catalog.products.show', $product)
            ->with('success', __('messages.product_created'));
    }

    public function show(Request $request, Product $product): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        Gate::forUser($actor)->authorize('view', $product);

        $product->load([
            'category:id,name',
            'variants' => function ($variantQuery): void {
                $variantQuery->orderBy('name')->orderBy('id')->with([
                    'unit:id,code,name,allows_decimal',
                    'packs' => function ($packQuery): void {
                        $packQuery->orderBy('base_quantity')->orderBy('name')->orderBy('id');
                    },
                ]);
            },
        ]);

        $categories = array_map(
            static fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'parent_id' => $row['parent_id'],
                'path_label' => $row['path_label'],
            ],
            CategoryTree::build(Category::query()->get()),
        );

        $units = Unit::query()
            ->orderBy('code')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'allows_decimal'])
            ->map(static fn (Unit $unit): array => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'allows_decimal' => (bool) $unit->allows_decimal,
            ])
            ->values()
            ->all();

        return Inertia::render('catalog/products/show', [
            'product' => [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'name_ur' => $product->name_ur,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name ?? '',
                'track_stock' => (bool) $product->track_stock,
                'is_active' => (bool) $product->is_active,
            ],
            'variants' => $product->variants->map(static fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'name' => $variant->name,
                'unit_id' => $variant->unit_id,
                'unit_code' => $variant->unit?->code ?? '',
                'unit_name' => $variant->unit?->name ?? '',
                'unit_allows_decimal' => (bool) ($variant->unit?->allows_decimal ?? false),
                'reorder_level' => (string) $variant->reorder_level,
                'reorder_level_display' => Quantity::formatDisplay((string) $variant->reorder_level),
                'is_active' => (bool) $variant->is_active,
                'packs' => $variant->packs->map(static fn (VariantPack $pack): array => [
                    'id' => $pack->id,
                    'name' => $pack->name,
                    'base_quantity' => (string) $pack->base_quantity,
                    'base_quantity_display' => Quantity::formatDisplay((string) $pack->base_quantity),
                    'price_paisa' => (int) $pack->price_paisa,
                    'price_decimal' => Money::formatDecimal((int) $pack->price_paisa),
                    'price_formatted' => Money::formatPkr((int) $pack->price_paisa),
                    'barcode' => $pack->barcode,
                    'is_active' => (bool) $pack->is_active,
                ])->values()->all(),
            ])->values()->all(),
            'categories' => $categories,
            'units' => $units,
            'canManage' => $actor->canManageCatalog(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product, UpdateProduct $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();
        $redirectTo = $validated['redirect_to'] ?? 'index';
        unset($validated['redirect_to']);

        try {
            $updated = $action->execute($actor, $product, $validated);
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateProductCode($exception);
        }

        if ($redirectTo === 'show') {
            return to_route('catalog.products.show', $updated)
                ->with('success', __('messages.product_updated'));
        }

        return to_route('catalog.products.index')
            ->with('success', __('messages.product_updated'));
    }

    private function rethrowDuplicateProductCode(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->getMessage(), 'products_tenant_id_code_unique')) {
            throw ValidationException::withMessages([
                'code' => __('messages.duplicate_product_code'),
            ]);
        }

        throw $exception;
    }
}
