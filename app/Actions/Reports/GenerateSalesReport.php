<?php

namespace App\Actions\Reports;

use App\Data\Reports\SalesReport;
use App\Data\Reports\SalesReportBranchRow;
use App\Data\Reports\SalesReportCashierRow;
use App\Data\Reports\SalesReportPeriodRow;
use App\Data\Reports\SalesReportTotals;
use App\Enums\SalesReportPeriod;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Support\Money;
use App\Support\TenantContext;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class GenerateSalesReport
{
    private const int MIN_REPORT_YEAR = 1900;

    private const int MAX_REPORT_YEAR = 9998;

    private const int GROUPING_SUMMARY = 7;

    private const int GROUPING_PERIOD = 3;

    private const int GROUPING_BRANCH = 5;

    private const int GROUPING_CASHIER = 6;

    /**
     * Generate a read-only daily, weekly (ISO Monday), or monthly sales and profit report
     * scoped to the actor's tenant, branch, role, and optional filters in branch-local time.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): SalesReport
    {
        Gate::forUser($actor)->authorize('viewAny', Sale::class);

        $period = $this->parsePeriod($input['period'] ?? null);
        $fromDate = $this->parseDate($input['from_date'] ?? null, 'from_date');
        $toDate = $this->parseDate($input['to_date'] ?? null, 'to_date');

        if ($toDate < $fromDate) {
            throw ValidationException::withMessages([
                'to_date' => __('messages.report_date_range_invalid'),
            ]);
        }

        $inclusiveDays = (int) $fromDate->diff($toDate)->days + 1;

        if ($inclusiveDays > $period->maxSpanDays()) {
            throw ValidationException::withMessages([
                'to_date' => __('messages.report_date_range_too_large'),
            ]);
        }

        $branchId = $this->parseOptionalPositiveInt($input, 'branch_id');
        $cashierId = $this->parseOptionalPositiveInt($input, 'cashier_id');
        $shiftId = $this->parseOptionalPositiveInt($input, 'shift_id');

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use (
            $actor,
            $period,
            $fromDate,
            $toDate,
            $branchId,
            $cashierId,
            $shiftId,
        ): SalesReport {
            $freshActor = User::withoutTenantScope()
                ->with('tenant')
                ->where('tenant_id', $actor->tenant_id)
                ->whereKey($actor->getKey())
                ->firstOrFail();

            Gate::forUser($freshActor)->authorize('viewAny', Sale::class);

            $branch = $this->resolveOptionalBranch($freshActor->tenant_id, $branchId);
            $shift = $this->resolveOptionalShift($freshActor->tenant_id, $shiftId);
            $cashier = $this->resolveOptionalCashier($freshActor->tenant_id, $cashierId);

            // Reject unauthorized branch/shift probes before cross-field validation so inaccessible IDs do not leak state.
            if ($branch !== null && ! $freshActor->canAccessBranch((int) $branch->getKey())) {
                throw new AuthorizationException;
            }

            if ($shift !== null && ! $freshActor->canAccessBranch((int) $shift->branch_id)) {
                throw new AuthorizationException;
            }

            if ($branch !== null && $shift !== null && (int) $shift->branch_id !== (int) $branch->getKey()) {
                throw ValidationException::withMessages([
                    'shift_id' => __('messages.invalid_shift_for_branch'),
                ]);
            }

            Gate::forUser($freshActor)->authorize('viewReport', [Sale::class, $branch, $shift]);

            $this->authorizeCashierFilter($freshActor, $cashier);

            $scopedBranchId = $this->resolveScopedBranchId($freshActor, $branch, $shift);
            $scopedCashierId = $freshActor->isCashier()
                ? (int) $freshActor->getKey()
                : ($cashier !== null ? (int) $cashier->getKey() : null);
            $scopedShiftId = $shift !== null ? (int) $shift->getKey() : null;

            /** @var Collection<int, Branch> $inScopeBranches */
            $inScopeBranches = Branch::withoutTenantScope()
                ->where('tenant_id', $freshActor->tenant_id)
                ->when($scopedBranchId !== null, fn ($query) => $query->whereKey($scopedBranchId))
                ->select(['id', 'tenant_id', 'timezone'])
                ->orderBy('id')
                ->get();

            $effectiveBranch = $branch
                ?? ($scopedBranchId !== null ? $inScopeBranches->firstWhere('id', $scopedBranchId) : null);
            $includesProfit = Gate::forUser($freshActor)->allows('viewProfitReport', [Sale::class, $effectiveBranch]);

            $uniqueTimezones = $inScopeBranches->pluck('timezone')->unique()->values();
            $reportTimezone = $uniqueTimezones->count() === 1 ? (string) $uniqueTimezones->first() : null;

            $fromDateStr = $fromDate->format('Y-m-d');
            $toDateStr = $toDate->format('Y-m-d');

            if ($inScopeBranches->isEmpty()) {
                return new SalesReport(
                    period: $period,
                    fromDate: $fromDateStr,
                    toDate: $toDateStr,
                    timezone: $reportTimezone,
                    branchId: $scopedBranchId,
                    cashierId: $scopedCashierId,
                    shiftId: $scopedShiftId,
                    includesProfit: $includesProfit,
                    summary: SalesReportTotals::zero($includesProfit),
                    periods: $this->buildDensePeriods($period, $fromDate, $toDate, [], $includesProfit),
                    branches: [],
                    cashiers: [],
                );
            }

            $rows = $this->queryAggregatedRows(
                tenantId: (int) $freshActor->tenant_id,
                inScopeBranches: $inScopeBranches,
                period: $period,
                fromDate: $fromDate,
                toDate: $toDate,
                scopedCashierId: $scopedCashierId,
                scopedShiftId: $scopedShiftId,
                includesProfit: $includesProfit,
            );

            $summary = SalesReportTotals::zero($includesProfit);
            /** @var array<string, SalesReportTotals> $periodTotals */
            $periodTotals = [];
            /** @var list<SalesReportBranchRow> $branches */
            $branches = [];
            /** @var list<SalesReportCashierRow> $cashiers */
            $cashiers = [];

            foreach ($rows as $row) {
                $totals = $this->hydrateTotals($row, $includesProfit);
                $mask = (int) $row->grouping_mask;

                if ($mask === self::GROUPING_SUMMARY) {
                    $summary = $totals;
                } elseif ($mask === self::GROUPING_PERIOD) {
                    $periodTotals[(string) $row->period_start] = $totals;
                } elseif ($mask === self::GROUPING_BRANCH) {
                    $branches[] = new SalesReportBranchRow(
                        branchId: (int) $row->branch_id,
                        branchName: (string) $row->branch_name,
                        timezone: (string) $row->branch_timezone,
                        totals: $totals,
                    );
                } elseif ($mask === self::GROUPING_CASHIER) {
                    $cashiers[] = new SalesReportCashierRow(
                        userId: (int) $row->user_id,
                        userName: (string) $row->user_name,
                        totals: $totals,
                    );
                }
            }

            return new SalesReport(
                period: $period,
                fromDate: $fromDateStr,
                toDate: $toDateStr,
                timezone: $reportTimezone,
                branchId: $scopedBranchId,
                cashierId: $scopedCashierId,
                shiftId: $scopedShiftId,
                includesProfit: $includesProfit,
                summary: $summary,
                periods: $this->buildDensePeriods($period, $fromDate, $toDate, $periodTotals, $includesProfit),
                branches: $branches,
                cashiers: $cashiers,
            );
        });
    }

    private function parsePeriod(mixed $value): SalesReportPeriod
    {
        if ($value instanceof SalesReportPeriod) {
            return $value;
        }

        if (is_string($value)) {
            $parsed = SalesReportPeriod::tryFrom(trim($value));

            if ($parsed !== null) {
                return $parsed;
            }
        }

        throw ValidationException::withMessages([
            'period' => __('messages.report_period_invalid'),
        ]);
    }

    private function parseDate(mixed $value, string $field): DateTimeImmutable
    {
        if (! is_string($value)) {
            throw ValidationException::withMessages([
                $field => __('messages.report_date_invalid'),
            ]);
        }

        $trimmed = trim($value);

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $matches)) {
            throw ValidationException::withMessages([
                $field => __('messages.report_date_invalid'),
            ]);
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if ($year < self::MIN_REPORT_YEAR || $year > self::MAX_REPORT_YEAR || ! checkdate($month, $day, $year)) {
            throw ValidationException::withMessages([
                $field => __('messages.report_date_invalid'),
            ]);
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $trimmed) {
            throw ValidationException::withMessages([
                $field => __('messages.report_date_invalid'),
            ]);
        }

        return $date;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function parseOptionalPositiveInt(array $input, string $field): ?int
    {
        if (! array_key_exists($field, $input) || $input[$field] === null) {
            return null;
        }

        try {
            return Money::parseWholePaisa($input[$field], allowZero: false, allowNegative: false);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                $field => __('validation.integer', ['attribute' => $field]),
            ]);
        }
    }

    private function resolveOptionalBranch(int $tenantId, ?int $branchId): ?Branch
    {
        if ($branchId === null) {
            return null;
        }

        $branch = Branch::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->whereKey($branchId)
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_id' => __('messages.invalid_branch_for_tenant'),
            ]);
        }

        return $branch;
    }

    private function resolveOptionalShift(int $tenantId, ?int $shiftId): ?Shift
    {
        if ($shiftId === null) {
            return null;
        }

        $shift = Shift::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->whereKey($shiftId)
            ->first();

        if ($shift === null) {
            throw ValidationException::withMessages([
                'shift_id' => __('messages.invalid_shift_for_tenant'),
            ]);
        }

        return $shift;
    }

    private function resolveOptionalCashier(int $tenantId, ?int $cashierId): ?User
    {
        if ($cashierId === null) {
            return null;
        }

        $cashier = User::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->whereKey($cashierId)
            ->first();

        if ($cashier === null) {
            throw ValidationException::withMessages([
                'cashier_id' => __('messages.invalid_cashier_for_tenant'),
            ]);
        }

        return $cashier;
    }

    private function authorizeCashierFilter(User $actor, ?User $cashier): void
    {
        if ($cashier === null) {
            return;
        }

        if ($actor->isCashier() && (int) $cashier->getKey() !== (int) $actor->getKey()) {
            throw new AuthorizationException;
        }

        if ($actor->isManager()
            && $cashier->branch_id !== null
            && (int) $cashier->branch_id !== (int) $actor->branch_id) {
            throw new AuthorizationException;
        }
    }

    private function resolveScopedBranchId(User $actor, ?Branch $branch, ?Shift $shift): ?int
    {
        if ($branch !== null) {
            return (int) $branch->getKey();
        }

        if ($shift !== null) {
            return (int) $shift->branch_id;
        }

        if (! $actor->canViewAllBranchReports()) {
            return (int) $actor->branch_id;
        }

        return null;
    }

    /**
     * Execute one atomic PostgreSQL MVCC GROUPING SETS query across summary, periods, branches, and cashiers.
     *
     * @param  Collection<int, Branch>  $inScopeBranches
     * @return list<object>
     */
    private function queryAggregatedRows(
        int $tenantId,
        Collection $inScopeBranches,
        SalesReportPeriod $period,
        DateTimeImmutable $fromDate,
        DateTimeImmutable $toDate,
        ?int $scopedCashierId,
        ?int $scopedShiftId,
        bool $includesProfit,
    ): array {
        $appTimezone = (string) config('app.timezone', 'Asia/Karachi');
        $fromDateStart = $fromDate->format('Y-m-d').' 00:00:00';
        $toDateNextStart = $toDate->modify('+1 day')->format('Y-m-d').' 00:00:00';

        [$minAppCreatedAt, $maxAppCreatedAt] = $this->computeAppCreatedAtWindow(
            $inScopeBranches->pluck('timezone')->unique()->all(),
            $fromDateStart,
            $toDateNextStart,
            $appTimezone,
        );

        $branchIds = $inScopeBranches
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $branchPlaceholders = implode(', ', array_fill(0, count($branchIds), '?'));

        $bindings = [
            $period->postgresTruncUnit(),
            $appTimezone,
            $tenantId,
            ...$branchIds,
            $minAppCreatedAt,
            $maxAppCreatedAt,
            $appTimezone,
            $fromDateStart,
            $appTimezone,
            $toDateNextStart,
        ];

        $extraFilters = '';

        if ($scopedCashierId !== null) {
            $extraFilters .= ' AND s.user_id = ?';
            $bindings[] = $scopedCashierId;
        }

        if ($scopedShiftId !== null) {
            $extraFilters .= ' AND s.shift_id = ?';
            $bindings[] = $scopedShiftId;
        }

        $cogsCte = '';
        $cogsSelect = '';
        $cogsJoin = '';

        if ($includesProfit) {
            $cogsCte = <<<'SQL'
, sale_cogs AS (
    SELECT
        si.sale_id,
        COALESCE(SUM(ROUND(si.quantity * si.base_quantity_per_pack * si.unit_cost * 100, 0)), 0) AS cogs_paisa
    FROM sale_items si
    INNER JOIN scoped_sales ss
        ON ss.sale_id = si.sale_id
    WHERE si.tenant_id = ?
    GROUP BY si.sale_id
)
SQL;
            $cogsSelect = ', COALESCE(SUM(COALESCE(sc.cogs_paisa, 0)), 0)::text AS cogs_paisa';
            $cogsJoin = 'LEFT JOIN sale_cogs sc ON sc.sale_id = ss.sale_id';
            $bindings[] = $tenantId;
        }

        $sql = <<<SQL
WITH scoped_sales AS (
    SELECT
        s.id AS sale_id,
        s.branch_id,
        b.name AS branch_name,
        b.timezone AS branch_timezone,
        s.user_id,
        u.name AS user_name,
        date_trunc(?, (s.created_at AT TIME ZONE ?) AT TIME ZONE b.timezone)::date AS period_start,
        s.subtotal_paisa,
        s.discount_paisa,
        s.tax_paisa,
        s.rounding_paisa,
        s.total_paisa
    FROM sales s
    INNER JOIN branches b
        ON b.tenant_id = s.tenant_id
        AND b.id = s.branch_id
    INNER JOIN users u
        ON u.tenant_id = s.tenant_id
        AND u.id = s.user_id
    WHERE s.tenant_id = ?
        AND s.branch_id IN ({$branchPlaceholders})
        AND s.created_at >= ?::timestamp
        AND s.created_at < ?::timestamp
        AND ((s.created_at AT TIME ZONE ?) AT TIME ZONE b.timezone) >= ?::timestamp
        AND ((s.created_at AT TIME ZONE ?) AT TIME ZONE b.timezone) < ?::timestamp
        {$extraFilters}
){$cogsCte}
SELECT
    GROUPING(ss.period_start, ss.branch_id, ss.user_id) AS grouping_mask,
    ss.period_start::text AS period_start,
    ss.branch_id,
    ss.branch_name,
    ss.branch_timezone,
    ss.user_id,
    ss.user_name,
    COUNT(*)::text AS sale_count,
    COALESCE(SUM(ss.subtotal_paisa), 0)::text AS gross_sales_paisa,
    COALESCE(SUM(ss.discount_paisa), 0)::text AS discount_paisa,
    COALESCE(SUM(ss.tax_paisa), 0)::text AS tax_paisa,
    COALESCE(SUM(ss.rounding_paisa), 0)::text AS rounding_paisa,
    COALESCE(SUM(ss.total_paisa), 0)::text AS net_sales_paisa{$cogsSelect}
FROM scoped_sales ss
{$cogsJoin}
GROUP BY GROUPING SETS (
    (),
    (ss.period_start),
    (ss.branch_id, ss.branch_name, ss.branch_timezone),
    (ss.user_id, ss.user_name)
)
ORDER BY
    grouping_mask ASC,
    ss.period_start ASC NULLS LAST,
    ss.branch_name ASC NULLS LAST,
    ss.branch_id ASC NULLS LAST,
    ss.user_name ASC NULLS LAST,
    ss.user_id ASC NULLS LAST
SQL;

        return DB::select($sql, $bindings);
    }

    /**
     * Compute conservative [min, max) bounds in config('app.timezone') across all in-scope branch
     * timezones (±2h DST margin) so PostgreSQL uses composite created_at indexes safely.
     *
     * @param  list<string>  $branchTimezones
     * @return array{0: string, 1: string}
     */
    private function computeAppCreatedAtWindow(
        array $branchTimezones,
        string $fromDateStart,
        string $toDateNextStart,
        string $appTimezone,
    ): array {
        $appTz = new DateTimeZone($appTimezone);
        $earliest = null;
        $latest = null;

        foreach ($branchTimezones as $tzName) {
            $branchTz = new DateTimeZone($tzName);

            $startInstant = (new DateTimeImmutable($fromDateStart, $branchTz))
                ->modify('-2 hours')
                ->setTimezone($appTz);

            $endInstant = (new DateTimeImmutable($toDateNextStart, $branchTz))
                ->modify('+2 hours')
                ->setTimezone($appTz);

            if ($earliest === null || $startInstant < $earliest) {
                $earliest = $startInstant;
            }

            if ($latest === null || $endInstant > $latest) {
                $latest = $endInstant;
            }
        }

        return [
            $earliest->format('Y-m-d H:i:s'),
            $latest->format('Y-m-d H:i:s'),
        ];
    }

    private function hydrateTotals(object $row, bool $includesProfit): SalesReportTotals
    {
        try {
            $saleCount = Money::parseWholePaisa((string) $row->sale_count, allowZero: true, allowNegative: false);
            $grossSalesPaisa = Money::parseWholePaisa((string) $row->gross_sales_paisa, allowZero: true, allowNegative: false);
            $discountPaisa = Money::parseWholePaisa((string) $row->discount_paisa, allowZero: true, allowNegative: false);
            $taxPaisa = Money::parseWholePaisa((string) $row->tax_paisa, allowZero: true, allowNegative: false);
            $roundingPaisa = Money::parseWholePaisa((string) $row->rounding_paisa, allowZero: true, allowNegative: true);
            $netSalesPaisa = Money::parseWholePaisa((string) $row->net_sales_paisa, allowZero: true, allowNegative: false);

            $cogsPaisa = null;
            $grossProfitPaisa = null;

            if ($includesProfit) {
                $cogsRaw = (string) $row->cogs_paisa;
                $cogsPaisa = Money::parseWholePaisa($cogsRaw, allowZero: true, allowNegative: false);
                $netRevenueExTax = Money::subtractExact((string) $row->gross_sales_paisa, (string) $row->discount_paisa);
                $grossProfitPaisa = Money::subtractPaisa($netRevenueExTax, $cogsRaw);
            }

            return new SalesReportTotals(
                saleCount: $saleCount,
                grossSalesPaisa: $grossSalesPaisa,
                discountPaisa: $discountPaisa,
                taxPaisa: $taxPaisa,
                roundingPaisa: $roundingPaisa,
                netSalesPaisa: $netSalesPaisa,
                cogsPaisa: $cogsPaisa,
                grossProfitPaisa: $grossProfitPaisa,
            );
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'report' => __('messages.report_total_overflow'),
            ]);
        }
    }

    /**
     * Build chronologically ordered dense calendar buckets zero-filling empty periods.
     *
     * @param  array<string, SalesReportTotals>  $periodTotals
     * @return list<SalesReportPeriodRow>
     */
    private function buildDensePeriods(
        SalesReportPeriod $period,
        DateTimeImmutable $fromDate,
        DateTimeImmutable $toDate,
        array $periodTotals,
        bool $includesProfit,
    ): array {
        $rows = [];

        if ($period === SalesReportPeriod::Daily) {
            $cursor = $fromDate;

            while ($cursor <= $toDate) {
                $key = $cursor->format('Y-m-d');
                $rows[] = new SalesReportPeriodRow(
                    periodStart: $key,
                    periodEnd: $key,
                    totals: $periodTotals[$key] ?? SalesReportTotals::zero($includesProfit),
                );
                $cursor = $cursor->modify('+1 day');
            }

            return $rows;
        }

        if ($period === SalesReportPeriod::Weekly) {
            $isoDayOffset = (int) $fromDate->format('N') - 1;
            $cursor = $fromDate->modify("-{$isoDayOffset} days");

            while ($cursor <= $toDate) {
                $key = $cursor->format('Y-m-d');
                $rows[] = new SalesReportPeriodRow(
                    periodStart: $key,
                    periodEnd: $cursor->modify('+6 days')->format('Y-m-d'),
                    totals: $periodTotals[$key] ?? SalesReportTotals::zero($includesProfit),
                );
                $cursor = $cursor->modify('+7 days');
            }

            return $rows;
        }

        $cursor = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $fromDate->format('Y-m-01'),
            new DateTimeZone('UTC'),
        );

        while ($cursor <= $toDate) {
            $key = $cursor->format('Y-m-d');
            $rows[] = new SalesReportPeriodRow(
                periodStart: $key,
                periodEnd: $cursor->format('Y-m-t'),
                totals: $periodTotals[$key] ?? SalesReportTotals::zero($includesProfit),
            );
            $cursor = $cursor->modify('+1 month');
        }

        return $rows;
    }
}
