<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\BranchStock;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\CategoryTree;
use App\Support\Quantity;
use App\Support\StockUi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BranchStockController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', BranchStock::class);

        $branchId = StockUi::branchFilter($actor, $request->query('branch_id'));
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $query = BranchStock::query()
            ->with(['branch:id,name', 'variant.product:id,name,code', 'variant.unit:id,code'])
            ->when(! $actor->isOwner(), fn ($query) => $query->where('branch_id', $actor->branch_id))
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->orderBy('branch_id')->orderBy('variant_id');

        if ($search !== '') {
            $query->whereHas('variant.product', function ($productQuery) use ($search): void {
                $productQuery->whereRaw("name ILIKE ? ESCAPE '\\'", [CategoryTree::escapeIlike($search)])
                    ->orWhereRaw("code ILIKE ? ESCAPE '\\'", [CategoryTree::escapeIlike($search)]);
            });
        }

        $page = $query->paginate(25)->withQueryString();

        return Inertia::render('stock/branch-stock', [
            'stocks' => StockUi::page($page, static fn (BranchStock $stock): array => [
                'id' => $stock->id,
                'branch_id' => $stock->branch_id,
                'branch_name' => $stock->branch?->name,
                'variant_id' => $stock->variant_id,
                'product_name' => $stock->variant?->product?->name,
                'product_code' => $stock->variant?->product?->code,
                'variant_name' => $stock->variant?->name,
                'unit_code' => $stock->variant?->unit?->code,
                'quantity' => Quantity::formatDisplay((string) $stock->quantity),
                'average_cost' => (string) $stock->average_cost,
                'average_cost_formatted' => 'Rs '.(string) $stock->average_cost,
                'low_stock' => $stock->variant !== null && Quantity::compare((string) $stock->quantity, (string) $stock->variant->reorder_level) <= 0,
            ]),
            'branches' => StockUi::branches($actor),
            'variants' => ProductVariant::query()->whereHas('product', fn ($query) => $query->where('track_stock', true))
                ->with('product:id,name,code')->orderBy('id')->get()
                ->map(static fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'label' => $variant->product->code.' · '.$variant->product->name.' / '.$variant->name,
                ])->all(),
            'filters' => ['branch_id' => $branchId ? (string) $branchId : '', 'search' => $search],
        ]);
    }
}
