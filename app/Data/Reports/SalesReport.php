<?php

namespace App\Data\Reports;

use App\Enums\SalesReportPeriod;
use InvalidArgumentException;

final readonly class SalesReport
{
    /**
     * @param  list<SalesReportPeriodRow>  $periods
     * @param  list<SalesReportBranchRow>  $branches
     * @param  list<SalesReportCashierRow>  $cashiers
     */
    public function __construct(
        public SalesReportPeriod $period,
        public string $fromDate,
        public string $toDate,
        public ?string $timezone,
        public ?int $branchId,
        public ?int $cashierId,
        public ?int $shiftId,
        public bool $includesProfit,
        public SalesReportTotals $summary,
        public array $periods,
        public array $branches,
        public array $cashiers,
    ) {
        if ($this->summary->hasProfit() !== $this->includesProfit) {
            throw new InvalidArgumentException('Summary profit visibility must match report includesProfit flag.');
        }

        foreach ($this->periods as $row) {
            if (! $row instanceof SalesReportPeriodRow || $row->totals->hasProfit() !== $this->includesProfit) {
                throw new InvalidArgumentException('Period rows must match report includesProfit flag.');
            }
        }

        foreach ($this->branches as $row) {
            if (! $row instanceof SalesReportBranchRow || $row->totals->hasProfit() !== $this->includesProfit) {
                throw new InvalidArgumentException('Branch rows must match report includesProfit flag.');
            }
        }

        foreach ($this->cashiers as $row) {
            if (! $row instanceof SalesReportCashierRow || $row->totals->hasProfit() !== $this->includesProfit) {
                throw new InvalidArgumentException('Cashier rows must match report includesProfit flag.');
            }
        }
    }

    /**
     * @return array{
     *     period: string,
     *     from_date: string,
     *     to_date: string,
     *     timezone: ?string,
     *     branch_id: ?int,
     *     cashier_id: ?int,
     *     shift_id: ?int,
     *     includes_profit: bool,
     *     summary: array<string, int>,
     *     periods: list<array<string, int|string>>,
     *     branches: list<array<string, int|string>>,
     *     cashiers: list<array<string, int|string>>
     * }
     */
    public function toArray(): array
    {
        return [
            'period' => $this->period->value,
            'from_date' => $this->fromDate,
            'to_date' => $this->toDate,
            'timezone' => $this->timezone,
            'branch_id' => $this->branchId,
            'cashier_id' => $this->cashierId,
            'shift_id' => $this->shiftId,
            'includes_profit' => $this->includesProfit,
            'summary' => $this->summary->toArray(),
            'periods' => array_map(
                static fn (SalesReportPeriodRow $row): array => $row->toArray(),
                $this->periods,
            ),
            'branches' => array_map(
                static fn (SalesReportBranchRow $row): array => $row->toArray(),
                $this->branches,
            ),
            'cashiers' => array_map(
                static fn (SalesReportCashierRow $row): array => $row->toArray(),
                $this->cashiers,
            ),
        ];
    }
}
