<?php

namespace App\Data\Reports;

final readonly class SalesReportPeriodRow
{
    public function __construct(
        public string $periodStart,
        public string $periodEnd,
        public SalesReportTotals $totals,
    ) {}

    /**
     * @return array{
     *     period_start: string,
     *     period_end: string,
     *     sale_count: int,
     *     gross_sales_paisa: int,
     *     discount_paisa: int,
     *     tax_paisa: int,
     *     rounding_paisa: int,
     *     net_sales_paisa: int,
     *     cogs_paisa?: int,
     *     gross_profit_paisa?: int
     * }
     */
    public function toArray(): array
    {
        return [
            'period_start' => $this->periodStart,
            'period_end' => $this->periodEnd,
            ...$this->totals->toArray(),
        ];
    }
}
