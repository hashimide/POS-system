<?php

namespace App\Http\Controllers\Stock;

use App\Actions\Purchasing\CreateDraftGoodsReceipt;
use App\Actions\Purchasing\DeleteDraftGoodsReceipt;
use App\Actions\Purchasing\PostGoodsReceipt;
use App\Actions\Purchasing\UpdateDraftGoodsReceipt;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\SaveGoodsReceiptRequest;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\StockUi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GoodsReceiptController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', GoodsReceipt::class);

        $branchId = StockUi::branchFilter($actor, $request->query('branch_id'));
        $status = in_array($request->query('status'), ['draft', 'posted'], true)
            ? (string) $request->query('status') : '';

        $page = GoodsReceipt::query()
            ->with(['branch:id,name', 'vendor:id,name,code'])
            ->withCount('items')->withSum('items', 'line_total_paisa')
            ->when(! $actor->isOwner(), fn ($query) => $query->where('branch_id', $actor->branch_id))
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return Inertia::render('stock/goods-receipts/index', [
            'receipts' => StockUi::page($page, static fn (GoodsReceipt $receipt): array => [
                'id' => $receipt->id,
                'branch_name' => $receipt->branch?->name,
                'vendor_name' => $receipt->vendor?->name,
                'received_on' => $receipt->received_on?->format('Y-m-d'),
                'vendor_invoice_no' => $receipt->vendor_invoice_no,
                'status' => $receipt->status->value,
                'grn_no' => $receipt->grn_no,
                'items_count' => (int) $receipt->items_count,
                'total_paisa' => (string) ($receipt->items_sum_line_total_paisa ?? 0),
                'total_formatted' => Money::formatPkr((int) ($receipt->items_sum_line_total_paisa ?? 0)),
            ]),
            'branches' => StockUi::branches($actor),
            'filters' => ['branch_id' => $branchId ? (string) $branchId : '', 'status' => $status],
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('create', GoodsReceipt::class);

        return Inertia::render('stock/goods-receipts/form', [
            'receipt' => null,
            ...$this->formOptions($actor),
        ]);
    }

    public function store(SaveGoodsReceiptRequest $request, CreateDraftGoodsReceipt $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $receipt = $action->execute($actor, $request->validated());

        return to_route('stock.goods-receipts.show', $receipt)
            ->with('success', __('messages.goods_receipt_draft_saved'));
    }

    public function show(Request $request, GoodsReceipt $goodsReceipt): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('view', $goodsReceipt);

        return Inertia::render('stock/goods-receipts/show', [
            'receipt' => $this->receipt($goodsReceipt),
        ]);
    }

    public function edit(Request $request, GoodsReceipt $goodsReceipt): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('update', $goodsReceipt);

        return Inertia::render('stock/goods-receipts/form', [
            'receipt' => $this->receipt($goodsReceipt),
            ...$this->formOptions($actor),
        ]);
    }

    public function update(SaveGoodsReceiptRequest $request, GoodsReceipt $goodsReceipt, UpdateDraftGoodsReceipt $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $action->execute($actor, $goodsReceipt, $request->validated());

        return to_route('stock.goods-receipts.show', $goodsReceipt)
            ->with('success', __('messages.goods_receipt_draft_saved'));
    }

    public function destroy(Request $request, GoodsReceipt $goodsReceipt, DeleteDraftGoodsReceipt $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $action->execute($actor, $goodsReceipt);

        return to_route('stock.goods-receipts.index')
            ->with('success', __('messages.goods_receipt_draft_deleted'));
    }

    public function post(Request $request, GoodsReceipt $goodsReceipt, PostGoodsReceipt $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $action->execute($actor, $goodsReceipt);

        return to_route('stock.goods-receipts.show', $goodsReceipt)
            ->with('success', __('messages.goods_receipt_posted'));
    }

    /** @return array<string, mixed> */
    private function formOptions(User $actor): array
    {
        return [
            'branches' => StockUi::branches($actor, activeOnly: true),
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])
                ->map(static fn (Vendor $vendor): array => ['id' => $vendor->id, 'name' => $vendor->name, 'code' => $vendor->code])->all(),
            'variants' => ProductVariant::query()->where('is_active', true)
                ->whereHas('product', fn ($query) => $query->where('is_active', true)->where('track_stock', true))
                ->with(['product:id,name,code', 'unit:id,code,allows_decimal', 'packs' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
                ->orderBy('id')->get()
                ->map(static fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'label' => $variant->product->code.' · '.$variant->product->name.' / '.$variant->name,
                    'unit_code' => $variant->unit->code,
                    'packs' => $variant->packs->map(static fn ($pack): array => [
                        'id' => $pack->id,
                        'name' => $pack->name,
                        'base_quantity' => Quantity::formatDisplay((string) $pack->base_quantity),
                    ])->all(),
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function receipt(GoodsReceipt $receipt): array
    {
        $receipt->load(['branch:id,name', 'vendor:id,name,code', 'postedBy:id,name', 'items.variant.product:id,name,code', 'items.variant.unit:id,code', 'items.variantPack:id,name']);
        $total = 0;
        $items = $receipt->items->map(static function (GoodsReceiptItem $item) use (&$total): array {
            $total = Money::addPaisa($total, (int) $item->line_total_paisa);

            return [
                'id' => $item->id,
                'variant_id' => $item->variant_id,
                'variant_pack_id' => $item->variant_pack_id,
                'product_name' => $item->variant?->product?->name,
                'product_code' => $item->variant?->product?->code,
                'variant_name' => $item->variant?->name,
                'pack_name' => $item->variantPack?->name,
                'unit_code' => $item->variant?->unit?->code,
                'quantity' => (string) $item->quantity,
                'base_quantity_per_pack' => (string) $item->base_quantity_per_pack,
                'unit_cost' => (string) $item->unit_cost,
                'line_total_paisa' => $item->line_total_paisa,
                'line_total_formatted' => Money::formatPkr((int) $item->line_total_paisa),
            ];
        })->all();

        return [
            'id' => $receipt->id,
            'branch_id' => $receipt->branch_id,
            'branch_name' => $receipt->branch?->name,
            'vendor_id' => $receipt->vendor_id,
            'vendor_name' => $receipt->vendor?->name,
            'vendor_invoice_no' => $receipt->vendor_invoice_no,
            'received_on' => $receipt->received_on?->format('Y-m-d'),
            'status' => $receipt->status->value,
            'grn_no' => $receipt->grn_no,
            'posted_at' => $receipt->posted_at?->toISOString(),
            'posted_by_name' => $receipt->postedBy?->name,
            'total_formatted' => Money::formatPkr($total),
            'items' => $items,
        ];
    }
}
