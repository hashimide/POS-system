<?php

namespace App\Support;

use InvalidArgumentException;

final class Cost
{
    public const int SCALE = 4;

    public const int MAX_WHOLE_DIGITS = 10;

    public const int EXACT_VALUE_SCALE = 7;

    /**
     * Validate and normalize a non-negative unit/average cost to an exact numeric(14,4) string without floats.
     */
    public static function normalize(mixed $value): string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_string($value)) {
            $raw = trim($value);
        } else {
            throw new InvalidArgumentException('Cost must be an integer or numeric string.');
        }

        if ($raw === '' || ! preg_match('/^(\d+)(?:\.(\d+))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Cost must be a non-negative decimal number.');
        }

        $whole = ltrim($matches[1], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fractionRaw = $matches[2] ?? '';

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            throw new InvalidArgumentException('Cost exceeds maximum supported precision.');
        }

        if (strlen($fractionRaw) > self::SCALE) {
            throw new InvalidArgumentException('Cost supports at most 4 decimal places.');
        }

        $fraction = str_pad($fractionRaw, self::SCALE, '0');

        return $whole.'.'.$fraction;
    }

    /**
     * Compute the exact unrounded PKR value (7 decimal places) of quantity (scale 3) * unit_cost (scale 4).
     */
    public static function multiplyExactValue(string $quantity, string $unitCost): string
    {
        $normalizedQuantity = Quantity::normalize($quantity, allowsDecimal: true, allowZero: true);
        $normalizedCost = self::normalize($unitCost);

        return bcmul($normalizedQuantity, $normalizedCost, self::EXACT_VALUE_SCALE);
    }

    /**
     * Sum two exact non-negative 7-decimal PKR value strings.
     */
    public static function addExactValues(string $left, string $right): string
    {
        return bcadd(
            self::normalizeExactValue($left),
            self::normalizeExactValue($right),
            self::EXACT_VALUE_SCALE
        );
    }

    /**
     * Compute server-side integer line_total_paisa from pack quantity and 4-decimal PKR unit cost (round half-up).
     */
    public static function lineTotalPaisa(string $quantity, string $unitCost): int
    {
        $exactPkr = self::multiplyExactValue($quantity, $unitCost);
        $paisaDecimal = bcmul($exactPkr, (string) Money::PAISA_PER_RUPEE, self::EXACT_VALUE_SCALE - 2);
        [$whole, $fraction] = explode('.', $paisaDecimal, 2);
        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;

        if ($fraction[0] >= '5') {
            $whole = bcadd($whole, '1', 0);
        }

        if (bccomp($whole, (string) PHP_INT_MAX, 0) > 0) {
            throw new InvalidArgumentException('Line total exceeds supported integer paisa range.');
        }

        return (int) $whole;
    }

    /**
     * Compute 4-decimal half-up weighted average cost per base unit using exact integer remainder comparison.
     */
    public static function weightedAverage(
        string $existingQty,
        string $existingAvgCost,
        string $incomingBaseQty,
        string $incomingTotalCost,
    ): string {
        $normalizedExistingQty = Quantity::normalize($existingQty, allowsDecimal: true, allowZero: true);
        $normalizedExistingAvg = self::normalize($existingAvgCost);
        $normalizedIncomingQty = Quantity::normalize($incomingBaseQty, allowsDecimal: true, allowZero: false);
        $normalizedIncomingValue = self::normalizeExactValue($incomingTotalCost);

        if (bccomp($normalizedExistingQty, '0.000', Quantity::SCALE) === 0) {
            $numerator = $normalizedIncomingValue;
            $denominator = $normalizedIncomingQty;
        } else {
            $existingValue = bcmul($normalizedExistingQty, $normalizedExistingAvg, self::EXACT_VALUE_SCALE);
            $numerator = bcadd($existingValue, $normalizedIncomingValue, self::EXACT_VALUE_SCALE);
            $denominator = Quantity::add($normalizedExistingQty, $normalizedIncomingQty);
        }

        // Exact integer ratio for round_half_up((numerator / denominator) * 10^4):
        // numerator has 7 fractional digits, denominator has 3 -> (numerator * 10^7) / (denominator * 10^3).
        $scaledNumerator = self::decimalToScaledInteger($numerator, self::EXACT_VALUE_SCALE);
        $scaledDenominator = self::decimalToScaledInteger($denominator, Quantity::SCALE);

        $quotient = bcdiv($scaledNumerator, $scaledDenominator, 0);
        $remainder = bcmod($scaledNumerator, $scaledDenominator, 0);

        if (bccomp(bcmul($remainder, '2', 0), $scaledDenominator, 0) >= 0) {
            $quotient = bcadd($quotient, '1', 0);
        }

        $padded = str_pad($quotient, self::SCALE + 1, '0', STR_PAD_LEFT);
        $whole = ltrim(substr($padded, 0, -self::SCALE), '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = substr($padded, -self::SCALE);

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            throw new InvalidArgumentException('Weighted average cost exceeds maximum supported precision.');
        }

        return $whole.'.'.$fraction;
    }

    private static function normalizeExactValue(string $value): string
    {
        $raw = trim($value);

        if ($raw === '' || ! preg_match('/^(\d+)(?:\.(\d+))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Exact value must be a non-negative decimal number.');
        }

        $whole = ltrim($matches[1], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fractionRaw = $matches[2] ?? '';

        if (strlen($fractionRaw) > self::EXACT_VALUE_SCALE) {
            throw new InvalidArgumentException('Exact value supports at most 7 decimal places.');
        }

        return $whole.'.'.str_pad($fractionRaw, self::EXACT_VALUE_SCALE, '0');
    }

    private static function decimalToScaledInteger(string $decimal, int $scale): string
    {
        [$whole, $fraction] = explode('.', $decimal, 2);
        $digits = ltrim($whole.str_pad($fraction, $scale, '0'), '0');

        return $digits === '' ? '0' : $digits;
    }
}
