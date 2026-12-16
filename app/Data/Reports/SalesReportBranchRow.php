<?php

namespace App\Data\Reports;

final readonly class SalesReportBranchRow
{
    public function __construct(
        public int $branchId,
        public string $branchName,
        public string $timezone,
        public SalesReportTotals $totals,
    ) {}

    /**
     * @return array{
     *     branch_id: int,
     *     branch_name: string,
     *     timezone: string,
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
            'branch_id' => $this->branchId,
            'branch_name' => $this->branchName,
            'timezone' => $this->timezone,
            ...$this->totals->toArray(),
        ];
    }
}
