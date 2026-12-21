<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Shifts\CloseShift;
use App\Actions\Shifts\OpenShift;
use App\Actions\Shifts\RecordCashMovement;
use App\Enums\CashMovementDirection;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CloseShiftRequest;
use App\Http\Requests\Pos\OpenShiftRequest;
use App\Http\Requests\Pos\StoreCashMovementRequest;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\User;
use App\Support\Money;
use App\Support\StockUi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Shift::class);

        $branchId = StockUi::branchFilter($actor, $request->query('branch_id'));
        $status = in_array($request->query('status'), ['open', 'closed'], true)
            ? (string) $request->query('status')
            : '';

        $query = $this->baseShiftQuery()
            ->when($actor->isCashier(), fn ($q) => $q->where('branch_id', $actor->branch_id)->where('user_id', $actor->id))
            ->when($actor->isManager(), fn ($q) => $q->where('branch_id', $actor->branch_id))
            ->when($actor->isOwner() && $branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($status === 'open', fn ($q) => $q->whereNull('closed_at'))
            ->when($status === 'closed', fn ($q) => $q->whereNotNull('closed_at'))
            ->orderByRaw('CASE WHEN closed_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderByDesc('opened_at')
            ->orderByDesc('id');

        $page = $query->paginate(25)->withQueryString();

        $openShift = $this->baseShiftQuery()
            ->where('user_id', $actor->id)
            ->when(! $actor->isOwner(), fn ($q) => $q->where('branch_id', $actor->branch_id))
            ->whereNull('closed_at')
            ->first();

        if ($openShift !== null && ! $actor->canAccessBranch((int) $openShift->branch_id)) {
            $openShift = null;
        }

        $shiftIds = collect($page->items())->pluck('id')
            ->when($openShift !== null, fn ($ids) => $ids->push($openShift->id))
            ->unique()
            ->values()
            ->all();

        $cashSalesMap = $this->cashSalesByShift($actor->tenant_id, $shiftIds);

        return Inertia::render('pos/shifts/index', [
            'shifts' => StockUi::page($page, fn (Shift $shift): array => $this->projectShift($actor, $shift, $cashSalesMap)),
            'openShift' => $openShift ? $this->projectShift($actor, $openShift, $cashSalesMap) : null,
            'branches' => StockUi::branches($actor, activeOnly: true),
            'filterBranches' => StockUi::branches($actor),
            'filters' => [
                'branch_id' => $branchId ? (string) $branchId : '',
                'status' => $status,
            ],
        ]);
    }

    public function show(Request $request, Shift $shift): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('view', $shift);

        $shift->load([
            'branch:id,name,timezone',
            'user:id,name',
            'closedBy:id,name',
            'cashMovements' => fn ($q) => $q->with('user:id,name')->orderBy('id'),
        ]);

        $cashIn = 0;
        $cashOut = 0;
        $timezone = $shift->branch?->timezone ?? 'Asia/Karachi';

        $movements = $shift->cashMovements->map(static function (CashMovement $movement) use (&$cashIn, &$cashOut, $timezone): array {
            $amount = (int) $movement->amount_paisa;

            if ($movement->direction === CashMovementDirection::In) {
                $cashIn = Money::addPaisa($cashIn, $amount);
            } else {
                $cashOut = Money::addPaisa($cashOut, $amount);
            }

            return [
                'id' => $movement->id,
                'direction' => $movement->direction->value,
                'amount_paisa' => $amount,
                'amount_formatted' => Money::formatPkr($amount),
                'reason' => $movement->reason,
                'user_id' => $movement->user_id,
                'user_name' => $movement->user?->name ?? '',
                'created_at' => $movement->created_at?->toISOString() ?? '',
                'created_at_display' => $movement->created_at?->setTimezone($timezone)->format('Y-m-d H:i') ?? '',
            ];
        })->all();

        $shift->setAttribute('cash_in_paisa', $cashIn);
        $shift->setAttribute('cash_out_paisa', $cashOut);
        $cashSalesMap = $this->cashSalesByShift($actor->tenant_id, [$shift->id]);

        return Inertia::render('pos/shifts/show', [
            'shift' => [
                ...$this->projectShift($actor, $shift, $cashSalesMap),
                'cash_movements' => $movements,
            ],
        ]);
    }

    public function store(OpenShiftRequest $request, OpenShift $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $shift = $action->execute($actor, [
                'branch_id' => (int) $request->validated('branch_id'),
                'opening_cash_paisa' => $request->openingCashPaisa(),
                'note' => $request->validated('note'),
            ]);
        } catch (ValidationException $exception) {
            throw $this->remapErrors($exception, [
                'opening_cash_paisa' => 'opening_cash_pkr',
            ]);
        }

        return to_route('pos.shifts.show', $shift)
            ->with('success', __('messages.shift_opened'));
    }

    public function storeCashMovement(StoreCashMovementRequest $request, Shift $shift, RecordCashMovement $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $shift, [
                'direction' => $request->validated('direction'),
                'amount_paisa' => $request->amountPaisa(),
                'reason' => $request->validated('reason'),
            ]);
        } catch (ValidationException $exception) {
            throw $this->remapErrors($exception, [
                'amount_paisa' => 'amount_pkr',
            ]);
        }

        return back()->with('success', __('messages.cash_movement_recorded'));
    }

    public function close(CloseShiftRequest $request, Shift $shift, CloseShift $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $payload = [
            'counted_cash_paisa' => $request->countedCashPaisa(),
        ];

        if ($request->has('note')) {
            $payload['note'] = $request->validated('note');
        }

        try {
            $action->execute($actor, $shift, $payload);
        } catch (ValidationException $exception) {
            throw $this->remapErrors($exception, [
                'counted_cash_paisa' => 'counted_cash_pkr',
                'expected_cash_paisa' => 'counted_cash_pkr',
            ]);
        }

        return to_route('pos.shifts.show', $shift)
            ->with('success', __('messages.shift_closed'));
    }

    private function baseShiftQuery()
    {
        return Shift::query()
            ->with(['branch:id,name,timezone', 'user:id,name', 'closedBy:id,name'])
            ->withSum([
                'cashMovements as cash_in_paisa' => fn ($q) => $q->where('direction', CashMovementDirection::In->value),
            ], 'amount_paisa')
            ->withSum([
                'cashMovements as cash_out_paisa' => fn ($q) => $q->where('direction', CashMovementDirection::Out->value),
            ], 'amount_paisa');
    }

    /**
     * @param  list<int>  $shiftIds
     * @return array<int, int>
     */
    private function cashSalesByShift(int $tenantId, array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        return DB::table('payments')
            ->join('sales', function ($join): void {
                $join->on('sales.tenant_id', '=', 'payments.tenant_id')
                    ->on('sales.id', '=', 'payments.sale_id');
            })
            ->where('sales.tenant_id', $tenantId)
            ->whereIn('sales.shift_id', $shiftIds)
            ->where('payments.method', PaymentMethod::Cash->value)
            ->groupBy('sales.shift_id')
            ->selectRaw('sales.shift_id, COALESCE(SUM(payments.amount_paisa), 0)::bigint AS cash_sales_paisa')
            ->pluck('cash_sales_paisa', 'shift_id')
            ->map(static fn (mixed $value): int => (int) $value)
            ->all();
    }

    /**
     * @param  array<int, int>  $cashSalesMap
     * @return array<string, mixed>
     */
    private function projectShift(User $actor, Shift $shift, array $cashSalesMap): array
    {
        $timezone = $shift->branch?->timezone ?? 'Asia/Karachi';
        $openingCash = (int) $shift->opening_cash_paisa;
        $cashIn = (int) ($shift->getAttribute('cash_in_paisa') ?? 0);
        $cashOut = (int) ($shift->getAttribute('cash_out_paisa') ?? 0);
        $cashSales = $cashSalesMap[$shift->id] ?? 0;

        $expectedCash = $shift->isClosed() && $shift->expected_cash_paisa !== null
            ? (int) $shift->expected_cash_paisa
            : Money::subtractPaisa(Money::addExact($openingCash, $cashSales, $cashIn), $cashOut);

        $countedCash = $shift->counted_cash_paisa !== null ? (int) $shift->counted_cash_paisa : null;
        $variance = $shift->variancePaisa();

        return [
            'id' => $shift->id,
            'branch_id' => $shift->branch_id,
            'branch_name' => $shift->branch?->name ?? '',
            'user_id' => $shift->user_id,
            'cashier_name' => $shift->user?->name ?? '',
            'closed_by' => $shift->closed_by,
            'closed_by_name' => $shift->closedBy?->name,
            'status' => $shift->isOpen() ? 'open' : 'closed',
            'opened_at' => $shift->opened_at->toISOString(),
            'opened_at_display' => $shift->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
            'closed_at' => $shift->closed_at?->toISOString(),
            'closed_at_display' => $shift->closed_at?->setTimezone($timezone)->format('Y-m-d H:i'),
            'opening_cash_paisa' => $openingCash,
            'opening_cash_formatted' => Money::formatPkr($openingCash),
            'cash_sales_paisa' => $cashSales,
            'cash_sales_formatted' => Money::formatPkr($cashSales),
            'cash_in_paisa' => $cashIn,
            'cash_in_formatted' => Money::formatPkr($cashIn),
            'cash_out_paisa' => $cashOut,
            'cash_out_formatted' => Money::formatPkr($cashOut),
            'expected_cash_paisa' => $expectedCash,
            'expected_cash_formatted' => Money::formatPkr($expectedCash),
            'counted_cash_paisa' => $countedCash,
            'counted_cash_formatted' => $countedCash !== null ? Money::formatPkr($countedCash) : null,
            'variance_paisa' => $variance,
            'variance_formatted' => $variance !== null ? Money::formatPkr($variance) : null,
            'note' => $shift->note,
            'can_manage' => $shift->isOpen() && Gate::forUser($actor)->allows('close', $shift),
        ];
    }

    /**
     * @param  array<string, string>  $map
     */
    private function remapErrors(ValidationException $exception, array $map): ValidationException
    {
        $errors = $exception->errors();
        $mapped = [];

        foreach ($errors as $key => $messages) {
            $target = $map[$key] ?? $key;
            $mapped[$target] = array_merge($mapped[$target] ?? [], $messages);
        }

        return ValidationException::withMessages($mapped);
    }
}
