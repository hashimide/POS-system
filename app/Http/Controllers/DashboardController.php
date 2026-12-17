<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Shift;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['tenant', 'branch']);

        $appTimezone = (string) config('app.timezone', 'Asia/Karachi');
        $todayStats = $this->queryTodaySalesStats($user, $appTimezone);

        $metrics = [
            'scope' => $user->role->value,
            'todaySalesPaisa' => $todayStats['total_paisa'],
            'todaySalesFormatted' => Money::formatPkr($todayStats['total_paisa']),
            'todayReceiptsCount' => $todayStats['sale_count'],
        ];

        if ($user->isOwner()) {
            $metrics['activeBranchesCount'] = Branch::query()->where('is_active', true)->count();
            $metrics['activeStaffCount'] = User::query()->where('tenant_id', $user->tenant_id)->where('is_active', true)->count();
            $metrics['openShiftsCount'] = Shift::query()->whereNull('closed_at')->count();
            $metrics['activeProductsCount'] = Product::query()->where('is_active', true)->count();
            $metrics['activeVendorsCount'] = Vendor::query()->where('is_active', true)->count();
        } elseif ($user->isManager()) {
            $metrics['openShiftsCount'] = Shift::query()
                ->where('branch_id', $user->branch_id)
                ->whereNull('closed_at')
                ->count();
            $metrics['activeProductsCount'] = Product::query()->where('is_active', true)->count();
            $metrics['activeVendorsCount'] = Vendor::query()->where('is_active', true)->count();
        } else {
            $openShift = Shift::query()
                ->where('user_id', $user->id)
                ->where('branch_id', $user->branch_id)
                ->whereNull('closed_at')
                ->first(['id', 'opened_at']);

            $metrics['openShift'] = $openShift !== null ? [
                'id' => $openShift->id,
                'opened_at' => $openShift->opened_at?->toISOString(),
            ] : null;
            $metrics['discountCapPercent'] = $user->tenant !== null
                ? Money::formatBpsAsPercent($user->tenant->cashier_max_discount_bps)
                : '0.00';
        }

        return Inertia::render('dashboard', [
            'metrics' => $metrics,
        ]);
    }

    /**
     * Query today's live sales total and receipt count in each branch's local timezone.
     *
     * @return array{sale_count: int, total_paisa: int}
     */
    private function queryTodaySalesStats(User $user, string $appTimezone): array
    {
        $nowInAppTimezone = CarbonImmutable::now($appTimezone);
        $windowStart = $nowInAppTimezone->subHours(30)->format('Y-m-d H:i:s');
        $windowEnd = $nowInAppTimezone->addHours(30)->format('Y-m-d H:i:s');

        $query = DB::table('sales')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'sales.branch_id')
                    ->on('branches.tenant_id', '=', 'sales.tenant_id');
            })
            ->where('sales.tenant_id', $user->tenant_id)
            ->where('sales.created_at', '>=', $windowStart)
            ->where('sales.created_at', '<=', $windowEnd)
            ->whereRaw(
                '(sales.created_at AT TIME ZONE ? AT TIME ZONE branches.timezone)::date = (CURRENT_TIMESTAMP AT TIME ZONE branches.timezone)::date',
                [$appTimezone],
            );

        if ($user->isManager()) {
            $query->where('sales.branch_id', $user->branch_id);
        } elseif ($user->isCashier()) {
            $query->where('sales.branch_id', $user->branch_id)
                ->where('sales.user_id', $user->id);
        }

        $row = $query->selectRaw('COUNT(*)::bigint AS sale_count, COALESCE(SUM(sales.total_paisa), 0)::text AS total_paisa')->first();

        return [
            'sale_count' => (int) ($row->sale_count ?? 0),
            'total_paisa' => Money::parseWholePaisa((string) ($row->total_paisa ?? '0'), allowZero: true, allowNegative: false),
        ];
    }
}
