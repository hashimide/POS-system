<?php

namespace App\Http\Controllers\Stock;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Quantity;
use App\Support\StockUi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MovementController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', StockMovement::class);

        $branchId = StockUi::branchFilter($actor, $request->query('branch_id'));
        $type = in_array($request->query('type'), ['grn', 'adjustment', 'sale'], true)
            ? (string) $request->query('type') : '';

        $page = StockMovement::query()
            ->with(['branch:id,name', 'variant.product:id,name,code', 'variant.unit:id,code', 'user:id,name'])
            ->when(! $actor->isOwner(), fn ($query) => $query->where('branch_id', $actor->branch_id))
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->when($type, fn ($query) => $query->where('type', $type))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return Inertia::render('stock/movements', [
            'movements' => StockUi::page($page, static fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'created_at' => $movement->created_at?->toISOString(),
                'branch_name' => $movement->branch?->name,
                'product_name' => $movement->variant?->product?->name,
                'product_code' => $movement->variant?->product?->code,
                'variant_name' => $movement->variant?->name,
                'unit_code' => $movement->variant?->unit?->code,
                'type' => $movement->type->value,
                'quantity' => Quantity::formatDisplay((string) $movement->quantity),
                'note' => $movement->note,
                'actor_name' => $movement->user?->name,
                'reference_id' => $movement->type === StockMovementType::Grn ? $movement->reference_id : null,
            ]),
            'branches' => StockUi::branches($actor),
            'filters' => ['branch_id' => $branchId ? (string) $branchId : '', 'type' => $type],
        ]);
    }
}
