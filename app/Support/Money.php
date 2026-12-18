<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public const int PAISA_PER_RUPEE = 100;

    /**
     * Parse a PKR rupee integer or numeric string into whole integer paisa without float arithmetic.
     */
    public static function parsePkrToPaisa(mixed $amount): int
    {
        if (is_int($amount)) {
            $maxRupees = intdiv(PHP_INT_MAX, self::PAISA_PER_RUPEE);
            $minRupees = intdiv(PHP_INT_MIN, self::PAISA_PER_RUPEE);

            if ($amount > $maxRupees || $amount < $minRupees) {
                throw new InvalidArgumentException('Amount exceeds supported integer paisa range.');
            }

            return $amount * self::PAISA_PER_RUPEE;
        }

        if (! is_string($amount)) {
            throw new InvalidArgumentException('Amount must be an integer or numeric string, not a float or other type.');
        }

        $trimmed = trim($amount);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Amount cannot be empty.');
        }

        $negative = false;

        if ($trimmed[0] === '-' || $trimmed[0] === '+') {
            $negative = $trimmed[0] === '-';
            $trimmed = substr($trimmed, 1);
        }

        if (! preg_match('/^(?:(\d+|\d{1,3}(?:,\d{3})+))(?:\.(\d{1,2}))?$/', $trimmed, $matches)) {
            throw new InvalidArgumentException('Amount must be a valid PKR value with at most 2 decimal places.');
        }

        $whole = ltrim(str_replace(',', '', $matches[1]), '0');
        $fraction = str_pad($matches[2] ?? '', 2, '0');
        $paisaDigits = ltrim($whole.$fraction, '0');

        if ($paisaDigits === '') {
            return 0;
        }

        if ($negative) {
            $minMagnitude = substr((string) PHP_INT_MIN, 1);

            if (self::compareUnsignedDigitStrings($paisaDigits, $minMagnitude) > 0) {
                throw new InvalidArgumentException('Amount exceeds supported integer paisa range.');
            }

            if ($paisaDigits === $minMagnitude) {
                return PHP_INT_MIN;
            }

            return -((int) $paisaDigits);
        }

        $maxMagnitude = (string) PHP_INT_MAX;

        if (self::compareUnsignedDigitStrings($paisaDigits, $maxMagnitude) > 0) {
            throw new InvalidArgumentException('Amount exceeds supported integer paisa range.');
        }

        return (int) $paisaDigits;
    }

    /**
     * Parse a whole integer paisa input (int or base-10 integer string) without float arithmetic.
     */
    public static function parseWholePaisa(mixed $amount, bool $allowZero = true, bool $allowNegative = false): int
    {
        if (is_int($amount)) {
            if (! $allowNegative && $amount < 0) {
                throw new InvalidArgumentException('Amount cannot be negative.');
            }

            if (! $allowZero && $amount === 0) {
                throw new InvalidArgumentException('Amount must be non-zero.');
            }

            return $amount;
        }

        if (! is_string($amount)) {
            throw new InvalidArgumentException('Amount must be a whole integer paisa value, not a float or other type.');
        }

        $trimmed = trim($amount);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Amount cannot be empty.');
        }

        $pattern = $allowNegative ? '/^([+-])?(\d+)$/' : '/^(\+)?(\d+)$/';

        if (! preg_match($pattern, $trimmed, $matches)) {
            throw new InvalidArgumentException('Amount must be a valid whole integer paisa value.');
        }

        $negative = $matches[1] === '-';
        $digits = ltrim($matches[2], '0');

        if ($digits === '') {
            if (! $allowZero) {
                throw new InvalidArgumentException('Amount must be non-zero.');
            }

            return 0;
        }

        if ($negative) {
            $minMagnitude = substr((string) PHP_INT_MIN, 1);

            if (self::compareUnsignedDigitStrings($digits, $minMagnitude) > 0) {
                throw new InvalidArgumentException('Amount exceeds supported integer paisa range.');
            }

            if ($digits === $minMagnitude) {
                return PHP_INT_MIN;
            }

            return -((int) $digits);
        }

        $maxMagnitude = (string) PHP_INT_MAX;

        if (self::compareUnsignedDigitStrings($digits, $maxMagnitude) > 0) {
            throw new InvalidArgumentException('Amount exceeds supported integer paisa range.');
        }

        return (int) $digits;
    }

    /**
     * Sum exact whole-integer paisa terms using arbitrary-precision BCMath arithmetic.
     */
    public static function addExact(int|string ...$terms): string
    {
        $total = '0';

        foreach ($terms as $term) {
            $total = bcadd($total, self::normalizeExactInteger($term), 0);
        }

        return $total;
    }

    /**
     * Subtract exact whole-integer paisa values using arbitrary-precision BCMath arithmetic.
     */
    public static function subtractExact(int|string $minuend, int|string $subtrahend): string
    {
        return bcsub(
            self::normalizeExactInteger($minuend),
            self::normalizeExactInteger($subtrahend),
            0,
        );
    }

    /**
     * Sum exact whole-integer paisa terms and enforce 64-bit signed integer bounds.
     */
    public static function addPaisa(int|string ...$terms): int
    {
        return self::parseWholePaisa(self::addExact(...$terms), allowZero: true, allowNegative: true);
    }

    /**
     * Subtract exact whole-integer paisa values and enforce 64-bit signed integer bounds.
     */
    public static function subtractPaisa(int|string $minuend, int|string $subtrahend): int
    {
        return self::parseWholePaisa(
            self::subtractExact($minuend, $subtrahend),
            allowZero: true,
            allowNegative: true,
        );
    }

    /**
     * Multiply an exact 3-decimal quantity by a non-negative integer unit price in paisa (round half-up).
     */
    public static function multiplyQuantityByPaisa(string $quantity, int $unitPricePaisa): int
    {
        if ($unitPricePaisa < 0) {
            throw new InvalidArgumentException('Unit price in paisa cannot be negative.');
        }

        $normalizedQuantity = Quantity::normalize($quantity, allowsDecimal: true, allowZero: true);
        $product = bcmul($normalizedQuantity, (string) $unitPricePaisa, Quantity::SCALE);
        [$whole, $fraction] = explode('.', $product, 2);

        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;

        if ($fraction[0] >= '5') {
            $whole = bcadd($whole, '1', 0);
        }

        return self::parseWholePaisa($whole, allowZero: true, allowNegative: false);
    }

    /**
     * Determine whether a line discount exceeds the allowed basis-point cap (discount * 10000 > gross * bps) without overflow.
     */
    public static function exceedsDiscountBps(int $discountPaisa, int $grossPaisa, int $maxDiscountBps): bool
    {
        if ($discountPaisa < 0 || $grossPaisa < 0 || $maxDiscountBps < 0 || $maxDiscountBps > 10_000) {
            throw new InvalidArgumentException('Discount parameters must be non-negative and basis points must be within 0..10000.');
        }

        return bccomp(
            bcmul((string) $discountPaisa, '10000', 0),
            bcmul((string) $grossPaisa, (string) $maxDiscountBps, 0),
            0,
        ) > 0;
    }

    /**
     * Parse a percentage value (0 to 100, up to 2 decimals) into exact basis points (0..10000) without float math.
     */
    public static function parsePercentToBps(mixed $percent): int
    {
        if (is_int($percent)) {
            if ($percent < 0 || $percent > 100) {
                throw new InvalidArgumentException('Percentage must be between 0 and 100.');
            }

            return $percent * 100;
        }

        if (! is_string($percent)) {
            throw new InvalidArgumentException('Percentage must be an integer or numeric string with at most 2 decimal places.');
        }

        $trimmed = trim($percent);

        if ($trimmed === '' || ! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $trimmed, $matches)) {
            throw new InvalidArgumentException('Percentage must be a valid non-negative number between 0 and 100 with at most 2 decimal places.');
        }

        $whole = ltrim($matches[1], '0');
        $fraction = str_pad($matches[2] ?? '', 2, '0');
        $bpsDigits = ltrim($whole.$fraction, '0');

        if ($bpsDigits === '') {
            return 0;
        }

        if (self::compareUnsignedDigitStrings($bpsDigits, '10000') > 0) {
            throw new InvalidArgumentException('Percentage must be between 0 and 100.');
        }

        return (int) $bpsDigits;
    }

    /**
     * Format basis points (0..10000) as an exact two-decimal percentage string (e.g., 500 -> "5.00").
     */
    public static function formatBpsAsPercent(int $bps): string
    {
        if ($bps < 0 || $bps > 10_000) {
            throw new InvalidArgumentException('Basis points must be within 0..10000.');
        }

        [, $whole, $fraction] = self::splitPaisa($bps);

        return $whole.'.'.$fraction;
    }

    /**
     * Format whole integer paisa as an exact two-decimal string (e.g., 1500 -> "15.00").
     */
    public static function formatDecimal(int $paisa): string
    {
        [$negative, $whole, $fraction] = self::splitPaisa($paisa);

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    /**
     * Format whole integer paisa as a comma-grouped PKR display string (e.g., 125075 -> "Rs 1,250.75").
     */
    public static function formatPkr(int $paisa, string $symbol = 'Rs'): string
    {
        [$negative, $whole, $fraction] = self::splitPaisa($paisa);
        $groupedWhole = strrev(implode(',', str_split(strrev($whole), 3)));

        return ($negative ? '-' : '').$symbol.' '.$groupedWhole.'.'.$fraction;
    }

    /**
     * Split integer paisa into sign, whole rupee digits, and two fractional paisa digits.
     *
     * @return array{0: bool, 1: string, 2: string}
     */
    private static function splitPaisa(int $paisa): array
    {
        $negative = $paisa < 0;
        $digits = $negative ? substr((string) $paisa, 1) : (string) $paisa;
        $padded = str_pad($digits, 3, '0', STR_PAD_LEFT);

        return [
            $negative,
            substr($padded, 0, -2),
            substr($padded, -2),
        ];
    }

    private static function normalizeExactInteger(int|string $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || ! preg_match('/^([+-])?(\d+)$/', $trimmed, $matches)) {
            throw new InvalidArgumentException('Value must be a whole integer paisa string.');
        }

        $digits = ltrim($matches[2], '0');

        if ($digits === '') {
            return '0';
        }

        return ($matches[1] === '-' ? '-' : '').$digits;
    }

    private static function compareUnsignedDigitStrings(string $left, string $right): int
    {
        $lengthDiff = strlen($left) <=> strlen($right);

        if ($lengthDiff !== 0) {
            return $lengthDiff;
        }

        return strcmp($left, $right);
    }
}
