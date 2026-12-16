<?php

use App\Data\Reports\SalesReport;
use App\Data\Reports\SalesReportBranchRow;
use App\Data\Reports\SalesReportCashierRow;
use App\Data\Reports\SalesReportPeriodRow;
use App\Data\Reports\SalesReportTotals;
use App\Enums\SalesReportPeriod;

test('sales report period enum maps postgres truncation units and span caps', function () {
    expect(SalesReportPeriod::values())->toBe(['daily', 'weekly', 'monthly'])
        ->and(SalesReportPeriod::Daily->postgresTruncUnit())->toBe('day')
        ->and(SalesReportPeriod::Weekly->postgresTruncUnit())->toBe('week')
        ->and(SalesReportPeriod::Monthly->postgresTruncUnit())->toBe('month')
        ->and(SalesReportPeriod::Daily->maxSpanDays())->toBe(366)
        ->and(SalesReportPeriod::Weekly->maxSpanDays())->toBe(1827)
        ->and(SalesReportPeriod::Monthly->maxSpanDays())->toBe(1827);
});

test('sales report totals include profit keys when present and allow negative gross profit', function () {
    $totals = new SalesReportTotals(
        saleCount: 2,
        grossSalesPaisa: 10000,
        discountPaisa: 10000,
        taxPaisa: 0,
        roundingPaisa: 0,
        netSalesPaisa: 0,
        cogsPaisa: 6500,
        grossProfitPaisa: -6500,
    );

    expect($totals->hasProfit())->toBeTrue()
        ->and($totals->toArray())->toBe([
            'sale_count' => 2,
            'gross_sales_paisa' => 10000,
            'discount_paisa' => 10000,
            'tax_paisa' => 0,
            'rounding_paisa' => 0,
            'net_sales_paisa' => 0,
            'cogs_paisa' => 6500,
            'gross_profit_paisa' => -6500,
        ]);
});

test('sales report omits cogs and gross profit keys everywhere when includesProfit is false', function () {
    $totals = new SalesReportTotals(
        saleCount: 3,
        grossSalesPaisa: 45000,
        discountPaisa: 5000,
        taxPaisa: 0,
        roundingPaisa: 0,
        netSalesPaisa: 40000,
    );

    $report = new SalesReport(
        period: SalesReportPeriod::Daily,
        fromDate: '2026-12-15',
        toDate: '2026-12-15',
        timezone: 'Asia/Karachi',
        branchId: 1,
        cashierId: 7,
        shiftId: 12,
        includesProfit: false,
        summary: $totals,
        periods: [new SalesReportPeriodRow('2026-12-15', '2026-12-15', $totals)],
        branches: [new SalesReportBranchRow(1, 'Main Branch', 'Asia/Karachi', $totals)],
        cashiers: [new SalesReportCashierRow(7, 'Ali Cashier', $totals)],
    );

    $payload = $report->toArray();

    expect($report->summary->cogsPaisa)->toBeNull()
        ->and($report->summary->grossProfitPaisa)->toBeNull()
        ->and($payload['includes_profit'])->toBeFalse()
        ->and($payload['summary'])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa'])
        ->and($payload['periods'][0])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa'])
        ->and($payload['branches'][0])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa'])
        ->and($payload['cashiers'][0])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa']);
});

test('sales report totals and report reject invalid profit state invariants', function () {
    expect(fn () => new SalesReportTotals(1, 1000, 0, 0, 0, 1000, cogsPaisa: 500, grossProfitPaisa: null))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => new SalesReportTotals(1, 1000, 0, 0, 0, 1000, cogsPaisa: -1, grossProfitPaisa: 1001))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => new SalesReportTotals(-1, 0, 0, 0, 0, 0))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => new SalesReport(
        period: SalesReportPeriod::Daily,
        fromDate: '2026-12-15',
        toDate: '2026-12-15',
        timezone: 'Asia/Karachi',
        branchId: 1,
        cashierId: null,
        shiftId: null,
        includesProfit: false,
        summary: SalesReportTotals::zero(includeProfit: false),
        periods: [new SalesReportPeriodRow('2026-12-15', '2026-12-15', SalesReportTotals::zero(includeProfit: true))],
        branches: [],
        cashiers: [],
    ))->toThrow(InvalidArgumentException::class);
});
