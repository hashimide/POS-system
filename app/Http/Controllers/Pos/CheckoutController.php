<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Catalog\FindVariantPackByBarcode;
use App\Actions\Sales\CompleteSale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CompleteSaleRequest;
use App\Models\BranchStock;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\CategoryTree;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('create', Sale::class);

        $openShift = $this->actorOpenShift($actor);
        $quickPacks = [];

        if ($openShift !== null && $openShift->branch?->is_active) {
            $packs = VariantPack::query()
                ->where('variant_packs.is_active', true)
                ->whereHas('variant', fn ($q) => $q->where('is_active', true)
                    ->whereHas('product', fn ($pq) => $pq->where('is_active', true)))
                ->with(['variant.product:id,code,name,name_ur,track_stock', 'variant.unit:id,code,allows_decimal'])
                ->join('product_variants', function ($join): void {
                    $join->on('product_variants.id', '=', 'variant_packs.variant_id')
                        ->on('product_variants.tenant_id', '=', 'variant_packs.tenant_id');
                })
                ->join('products', function ($join): void {
                    $join->on('products.id', '=', 'product_variants.product_id')
                        ->on('products.tenant_id', '=', 'product_variants.tenant_id');
                })
                ->orderBy('products.name')
                ->orderBy('variant_packs.base_quantity')
                ->orderBy('variant_packs.id')
                ->select('variant_packs.*')
                ->limit(24)
                ->get();

            $quickPacks = $this->projectPacksWithStock($actor, $openShift->branch_id, $packs);
        }

        return Inertia::render('pos/checkout', [
            'openShift' => $openShift ? [
                'id' => $openShift->id,
                'branch_id' => $openShift->branch_id,
                'branch_name' => $openShift->branch?->name ?? '',
                'branch_active' => (bool) ($openShift->branch?->is_active ?? false),
                'opened_at_display' => $openShift->opened_at->setTimezone($openShift->branch?->timezone ?? 'Asia/Karachi')->format('Y-m-d H:i'),
            ] : null,
            'quickPacks' => $quickPacks,
            'cashierMaxDiscountBps' => (int) ($actor->tenant?->cashier_max_discount_bps ?? 0),
            'canOverrideCashierDiscount' => $actor->canOverrideCashierDiscount(),
        ]);
    }

    public function lookupBarcode(Request $request, FindVariantPackByBarcode $findByBarcode): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('create', Sale::class);

        $openShift = $this->actorOpenShift($actor);

        if ($openShift === null || ! $openShift->branch?->is_active) {
            return response()->json([
                'message' => __('messages.checkout_open_shift_required'),
            ], 422);
        }

        $barcode = is_string($request->query('barcode')) ? trim($request->query('barcode')) : '';

        if ($barcode === '') {
            return response()->json([
                'message' => __('messages.checkout_barcode_not_found'),
            ], 422);
        }

        $pack = $findByBarcode->execute($actor, $barcode, onlyActive: true);

        if ($pack === null) {
            return response()->json([
                'message' => __('messages.checkout_barcode_not_found'),
            ], 404);
        }

        $projected = $this->projectPacksWithStock($actor, $openShift->branch_id, collect([$pack]));

        return response()->json([
            'pack' => $projected[0],
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('create', Sale::class);

        $openShift = $this->actorOpenShift($actor);

        if ($openShift === null || ! $openShift->branch?->is_active) {
            return response()->json([
                'message' => __('messages.checkout_open_shift_required'),
            ], 422);
        }

        $queryText = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $query = VariantPack::query()
            ->where('variant_packs.is_active', true)
            ->whereHas('variant', fn ($q) => $q->where('is_active', true)
                ->whereHas('product', fn ($pq) => $pq->where('is_active', true)))
            ->with(['variant.product:id,code,name,name_ur,track_stock', 'variant.unit:id,code,allows_decimal'])
            ->join('product_variants', function ($join): void {
                $join->on('product_variants.id', '=', 'variant_packs.variant_id')
                    ->on('product_variants.tenant_id', '=', 'variant_packs.tenant_id');
            })
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'product_variants.product_id')
                    ->on('products.tenant_id', '=', 'product_variants.tenant_id');
            })
            ->select('variant_packs.*');

        if ($queryText !== '') {
            $pattern = CategoryTree::escapeIlike($queryText);
            $query->where(function ($sub) use ($pattern): void {
                $sub->whereRaw("products.code ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("products.name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("products.name_ur ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("variant_packs.name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("variant_packs.barcode ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        $packs = $query
            ->orderBy('products.name')
            ->orderBy('variant_packs.base_quantity')
            ->orderBy('variant_packs.id')
            ->limit(20)
            ->get();

        return response()->json([
            'packs' => $this->projectPacksWithStock($actor, $openShift->branch_id, $packs),
        ]);
    }

    public function store(CompleteSaleRequest $request, CompleteSale $completeSale): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $sale = $completeSale->execute($actor, $request->toActionPayload());
        } catch (ValidationException $exception) {
            throw $this->remapSaleErrors($exception);
        }

        return to_route('pos.sales.show', ['sale' => $sale, 'print' => 1])
            ->with('success', __('messages.sale_completed'));
    }

    private function actorOpenShift(User $actor): ?Shift
    {
        $shift = Shift::query()
            ->with('branch:id,name,timezone,is_active')
            ->where('user_id', $actor->id)
            ->when(! $actor->isOwner(), fn ($q) => $q->where('branch_id', $actor->branch_id))
            ->whereNull('closed_at')
            ->first();

        if ($shift !== null && ! $actor->canAccessBranch((int) $shift->branch_id)) {
            return null;
        }

        return $shift;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, VariantPack>  $packs
     * @return list<array<string, mixed>>
     */
    private function projectPacksWithStock(User $actor, int $branchId, \Illuminate\Support\Collection $packs): array
    {
        $variantIds = $packs->pluck('variant_id')->unique()->values()->all();

        $stockByVariant = $variantIds === [] ? [] : BranchStock::query()
            ->where('tenant_id', $actor->tenant_id)
            ->where('branch_id', $branchId)
            ->whereIn('variant_id', $variantIds)
            ->pluck('quantity', 'variant_id')
            ->all();

        return $packs->map(static function (VariantPack $pack) use ($stockByVariant): array {
            $variant = $pack->variant;
            $product = $variant->product;
            $unit = $variant->unit;
            $trackStock = (bool) $product->track_stock;
            $rawStock = $trackStock ? (string) ($stockByVariant[$variant->id] ?? '0.000') : null;

            return [
                'id' => $pack->id,
                'variant_id' => $variant->id,
                'product_id' => $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'product_name_ur' => $product->name_ur,
                'variant_name' => $variant->name,
                'pack_name' => $pack->name,
                'base_quantity' => (string) $pack->base_quantity,
                'base_quantity_display' => Quantity::formatDisplay((string) $pack->base_quantity),
                'price_paisa' => (int) $pack->price_paisa,
                'price_decimal' => Money::formatDecimal((int) $pack->price_paisa),
                'price_formatted' => Money::formatPkr((int) $pack->price_paisa),
                'barcode' => $pack->barcode,
                'unit_code' => $unit->code,
                'allows_decimal' => (bool) $unit->allows_decimal,
                'track_stock' => $trackStock,
                'available_stock' => $rawStock,
                'available_stock_display' => $rawStock !== null ? Quantity::formatDisplay($rawStock) : null,
            ];
        })->values()->all();
    }

    private function remapSaleErrors(ValidationException $exception): ValidationException
    {
        $mapped = [];

        foreach ($exception->errors() as $key => $messages) {
            if ($key === 'payment.tendered_paisa') {
                $target = 'payment.tendered_pkr';
            } elseif (preg_match('/^items\.(\d+)\.discount_paisa$/', $key, $matches) === 1) {
                $target = "items.{$matches[1]}.discount_pkr";
            } else {
                $target = $key;
            }

            $mapped[$target] = array_merge($mapped[$target] ?? [], $messages);
        }

        return ValidationException::withMessages($mapped);
    }
}
