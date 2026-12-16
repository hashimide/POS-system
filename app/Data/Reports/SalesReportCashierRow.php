<?php

namespace App\Data\Reports;

final readonly class SalesReportCashierRow
{
    public function __construct(
        public int $userId,
        public string $userName,
        public SalesReportTotals $totals,
    ) {}

    /**
     * @return array{
     *     user_id: int,
     *     user_name: string,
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
            'user_id' => $this->userId,
            'user_name' => $this->userName,
            ...$this->totals->toArray(),
        ];
    }
}
