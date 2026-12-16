<?php

namespace App\Data\Reports;

use InvalidArgumentException;

final readonly class SalesReportTotals
{
    public function __construct(
        public int $saleCount,
        public int $grossSalesPaisa,
        public int $discountPaisa,
        public int $taxPaisa,
        public int $roundingPaisa,
        public int $netSalesPaisa,
        public ?int $cogsPaisa = null,
        public ?int $grossProfitPaisa = null,
    ) {
        if ($this->saleCount < 0) {
            throw new InvalidArgumentException('Sale count cannot be negative.');
        }

        if ($this->grossSalesPaisa < 0 || $this->discountPaisa < 0 || $this->taxPaisa < 0 || $this->netSalesPaisa < 0) {
            throw new InvalidArgumentException('Sales monetary totals cannot be negative.');
        }

        if (($this->cogsPaisa === null) !== ($this->grossProfitPaisa === null)) {
            throw new InvalidArgumentException('COGS and gross profit must both be provided or both be omitted.');
        }

        if ($this->cogsPaisa !== null && $this->cogsPaisa < 0) {
            throw new InvalidArgumentException('COGS cannot be negative.');
        }
    }

    public static function zero(bool $includeProfit): self
    {
        return new self(
            saleCount: 0,
            grossSalesPaisa: 0,
            discountPaisa: 0,
            taxPaisa: 0,
            roundingPaisa: 0,
            netSalesPaisa: 0,
            cogsPaisa: $includeProfit ? 0 : null,
            grossProfitPaisa: $includeProfit ? 0 : null,
        );
    }

    public function hasProfit(): bool
    {
        return $this->cogsPaisa !== null;
    }

    /**
     * @return array{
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
        $data = [
            'sale_count' => $this->saleCount,
            'gross_sales_paisa' => $this->grossSalesPaisa,
            'discount_paisa' => $this->discountPaisa,
            'tax_paisa' => $this->taxPaisa,
            'rounding_paisa' => $this->roundingPaisa,
            'net_sales_paisa' => $this->netSalesPaisa,
        ];

        if ($this->cogsPaisa !== null && $this->grossProfitPaisa !== null) {
            $data['cogs_paisa'] = $this->cogsPaisa;
            $data['gross_profit_paisa'] = $this->grossProfitPaisa;
        }

        return $data;
    }
}
