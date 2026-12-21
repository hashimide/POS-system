<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\CategoryTree;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\StockUi;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Sale::class);

        $branchId = StockUi::branchFilter($actor, $request->query('branch_id'));
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $rawShiftId = $request->query('shift_id');
        $shiftId = is_string($rawShiftId) && ctype_digit($rawShiftId) && (int) $rawShiftId > 0
            ? (int) $rawShiftId
            : null;
        $date = $this->parseDateFilter($request->query('date'));

        $query = Sale::query()
            ->with([
                'branch:id,name,timezone',
                'user:id,name',
                'payments:id,sale_id,method,amount_paisa,tendered_paisa,change_paisa',
            ])
            ->withCount('items')
            ->when($actor->isCashier(), fn ($q) => $q->where('branch_id', $actor->branch_id)->where('user_id', $actor->id))
            ->when($actor->isManager(), fn ($q) => $q->where('branch_id', $actor->branch_id))
            ->when($actor->isOwner() && $branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($shiftId !== null, fn ($q) => $q->where('shift_id', $shiftId))
            ->when($search !== '', fn ($q) => $q->whereRaw("receipt_no ILIKE ? ESCAPE '\\'", [CategoryTree::escapeIlike($search)]));

        if ($date !== '') {
            $appTimezone = (string) config('app.timezone', 'Asia/Karachi');
            $parsedDate = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
            $minCreatedAt = $parsedDate->subDay()->setTimezone($appTimezone)->toDateTimeString();
            $maxCreatedAt = $parsedDate->addDays(2)->setTimezone($appTimezone)->toDateTimeString();

            $query->whereBetween('sales.created_at', [$minCreatedAt, $maxCreatedAt])
                ->whereRaw(
                    'EXISTS (SELECT 1 FROM branches WHERE branches.tenant_id = sales.tenant_id AND branches.id = sales.branch_id AND ((sales.created_at AT TIME ZONE ?) AT TIME ZONE branches.timezone)::date = ?::date)',
                    [$appTimezone, $date],
                );
        }

        $query->orderByDesc('created_at')
            ->orderByDesc('id');

        $page = $query->paginate(25)->withQueryString();

        return Inertia::render('pos/sales/index', [
            'sales' => StockUi::page($page, static function (Sale $sale): array {
                $timezone = $sale->branch?->timezone ?? 'Asia/Karachi';
                /** @var Payment|null $payment */
                $payment = $sale->payments->first();

                return [
                    'id' => $sale->id,
                    'branch_id' => $sale->branch_id,
                    'branch_name' => $sale->branch?->name ?? '',
                    'shift_id' => $sale->shift_id,
                    'user_id' => $sale->user_id,
                    'cashier_name' => $sale->user?->name ?? '',
                    'receipt_no' => $sale->receipt_no,
                    'subtotal_paisa' => (int) $sale->subtotal_paisa,
                    'subtotal_formatted' => Money::formatPkr((int) $sale->subtotal_paisa),
                    'discount_paisa' => (int) $sale->discount_paisa,
                    'discount_formatted' => Money::formatPkr((int) $sale->discount_paisa),
                    'total_paisa' => (int) $sale->total_paisa,
                    'total_formatted' => Money::formatPkr((int) $sale->total_paisa),
                    'items_count' => (int) $sale->items_count,
                    'tendered_formatted' => $payment ? Money::formatPkr((int) $payment->tendered_paisa) : null,
                    'change_formatted' => $payment ? Money::formatPkr((int) $payment->change_paisa) : null,
                    'created_at' => $sale->created_at?->toISOString() ?? '',
                    'created_at_display' => $sale->created_at?->setTimezone($timezone)->format('Y-m-d H:i') ?? '',
                ];
            }),
            'branches' => StockUi::branches($actor),
            'filters' => [
                'branch_id' => $branchId ? (string) $branchId : '',
                'search' => $search,
                'shift_id' => $shiftId ? (string) $shiftId : '',
                'date' => $date,
            ],
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('view', $sale);

        $sale->load([
            'branch:id,name,address,timezone,receipt_header,receipt_footer',
            'user:id,name',
            'items' => fn ($q) => $q->select([
                'id',
                'sale_id',
                'variant_id',
                'variant_pack_id',
                'product_name',
                'variant_name',
                'pack_name',
                'base_quantity_per_pack',
                'quantity',
                'unit_price_paisa',
                'discount_paisa',
                'line_total_paisa',
            ])->orderBy('id'),
            'payments:id,sale_id,method,amount_paisa,tendered_paisa,change_paisa',
        ]);

        $timezone = $sale->branch?->timezone ?? 'Asia/Karachi';
        /** @var Payment|null $payment */
        $payment = $sale->payments->first();

        return Inertia::render('pos/sales/show', [
            'receipt' => [
                'id' => $sale->id,
                'receipt_no' => $sale->receipt_no,
                'shift_id' => $sale->shift_id,
                'branch' => [
                    'id' => $sale->branch_id,
                    'name' => $sale->branch?->name ?? '',
                    'address' => $sale->branch?->address,
                    'timezone' => $timezone,
                    'receipt_header' => $sale->branch?->receipt_header,
                    'receipt_footer' => $sale->branch?->receipt_footer,
                ],
                'cashier_name' => $sale->user?->name ?? '',
                'subtotal_paisa' => (int) $sale->subtotal_paisa,
                'subtotal_formatted' => Money::formatPkr((int) $sale->subtotal_paisa),
                'discount_paisa' => (int) $sale->discount_paisa,
                'discount_formatted' => Money::formatPkr((int) $sale->discount_paisa),
                'total_paisa' => (int) $sale->total_paisa,
                'total_formatted' => Money::formatPkr((int) $sale->total_paisa),
                'created_at' => $sale->created_at?->toISOString() ?? '',
                'created_at_display' => $sale->created_at?->setTimezone($timezone)->format('Y-m-d H:i') ?? '',
                'items' => $sale->items->map(static fn (SaleItem $item): array => [
                    'id' => $item->id,
                    'variant_id' => $item->variant_id,
                    'variant_pack_id' => $item->variant_pack_id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'pack_name' => $item->pack_name,
                    'base_quantity_per_pack' => (string) $item->base_quantity_per_pack,
                    'base_quantity_per_pack_display' => Quantity::formatDisplay((string) $item->base_quantity_per_pack),
                    'quantity' => (string) $item->quantity,
                    'quantity_display' => Quantity::formatDisplay((string) $item->quantity),
                    'unit_price_paisa' => (int) $item->unit_price_paisa,
                    'unit_price_formatted' => Money::formatPkr((int) $item->unit_price_paisa),
                    'discount_paisa' => (int) $item->discount_paisa,
                    'discount_formatted' => Money::formatPkr((int) $item->discount_paisa),
                    'line_total_paisa' => (int) $item->line_total_paisa,
                    'line_total_formatted' => Money::formatPkr((int) $item->line_total_paisa),
                ])->all(),
                'payment' => $payment ? [
                    'id' => $payment->id,
                    'method' => $payment->method->value,
                    'amount_paisa' => (int) $payment->amount_paisa,
                    'amount_formatted' => Money::formatPkr((int) $payment->amount_paisa),
                    'tendered_paisa' => (int) $payment->tendered_paisa,
                    'tendered_formatted' => Money::formatPkr((int) $payment->tendered_paisa),
                    'change_paisa' => (int) $payment->change_paisa,
                    'change_formatted' => Money::formatPkr((int) $payment->change_paisa),
                ] : null,
            ],
            'autoPrint' => $request->boolean('print'),
        ]);
    }

    private function parseDateFilter(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return '';
        }

        abort_unless(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $matches) === 1, 422);

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        abort_unless($year >= 1900 && $year <= 9998 && checkdate($month, $day, $year), 422);

        return $trimmed;
    }
}
