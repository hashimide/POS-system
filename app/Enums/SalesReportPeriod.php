<?php

namespace App\Enums;

enum SalesReportPeriod: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public const int MAX_DAILY_SPAN_DAYS = 366;

    public const int MAX_AGGREGATED_SPAN_DAYS = 1827;

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }

    public function postgresTruncUnit(): string
    {
        return match ($this) {
            self::Daily => 'day',
            self::Weekly => 'week',
            self::Monthly => 'month',
        };
    }

    public function maxSpanDays(): int
    {
        return match ($this) {
            self::Daily => self::MAX_DAILY_SPAN_DAYS,
            self::Weekly, self::Monthly => self::MAX_AGGREGATED_SPAN_DAYS,
        };
    }
}
