<?php

namespace App\Support;

use InvalidArgumentException;

final class Quantity
{
    public const int SCALE = 3;

    public const int MAX_WHOLE_DIGITS = 9;

    /**
     * Validate and normalize a non-negative quantity to an exact numeric(12,3) string without floats.
     */
    public static function normalize(mixed $value, bool $allowsDecimal, bool $allowZero = false): string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_string($value)) {
            $raw = trim($value);
        } else {
            throw new InvalidArgumentException('Quantity must be an integer or numeric string.');
        }

        if ($raw === '' || ! preg_match('/^(\d+)(?:\.(\d+))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Quantity must be a non-negative decimal number.');
        }

        $whole = ltrim($matches[1], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fractionRaw = $matches[2] ?? '';

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            throw new InvalidArgumentException('Quantity exceeds maximum supported precision.');
        }

        if (strlen($fractionRaw) > self::SCALE) {
            throw new InvalidArgumentException('Quantity supports at most 3 decimal places.');
        }

        $fraction = str_pad($fractionRaw, self::SCALE, '0');

        if (! $allowsDecimal && $fraction !== '000') {
            throw new InvalidArgumentException('This unit only allows whole-number quantities.');
        }

        if (! $allowZero && $whole === '0' && $fraction === '000') {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }

        return $whole.'.'.$fraction;
    }

    /**
     * Validate and normalize a signed non-zero quantity to an exact numeric(12,3) string without floats.
     */
    public static function normalizeSigned(mixed $value, bool $allowsDecimal): string
    {
        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_string($value)) {
            $raw = trim($value);
        } else {
            throw new InvalidArgumentException('Quantity must be an integer or numeric string.');
        }

        if ($raw === '' || ! preg_match('/^([+-])?(\d+)(?:\.(\d+))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Quantity must be a signed decimal number.');
        }

        $negative = $matches[1] === '-';
        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fractionRaw = $matches[3] ?? '';

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            throw new InvalidArgumentException('Quantity exceeds maximum supported precision.');
        }

        if (strlen($fractionRaw) > self::SCALE) {
            throw new InvalidArgumentException('Quantity supports at most 3 decimal places.');
        }

        $fraction = str_pad($fractionRaw, self::SCALE, '0');

        if (! $allowsDecimal && $fraction !== '000') {
            throw new InvalidArgumentException('This unit only allows whole-number quantities.');
        }

        if ($whole === '0' && $fraction === '000') {
            throw new InvalidArgumentException('Quantity must not be zero.');
        }

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    /**
     * Add two exact numeric(12,3) quantity strings using BCMath with overflow protection.
     */
    public static function add(string $left, string $right, bool $allowNegative = false): string
    {
        $normalizedLeft = self::normalizeSignedOrZero($left);
        $normalizedRight = self::normalizeSignedOrZero($right);
        $sum = bcadd($normalizedLeft, $normalizedRight, self::SCALE);

        if ($sum === '-0.000') {
            $sum = '0.000';
        }

        $unsigned = str_starts_with($sum, '-') ? substr($sum, 1) : $sum;
        [$whole] = explode('.', $unsigned, 2);

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            throw new InvalidArgumentException('Quantity exceeds maximum supported precision.');
        }

        if (! $allowNegative && str_starts_with($sum, '-')) {
            throw new InvalidArgumentException('Quantity cannot be negative.');
        }

        return $sum;
    }

    /**
     * Multiply two non-negative numeric(12,3) quantities and require an exact 3-decimal result without truncation.
     */
    public static function multiplyExact(string $left, string $right): string
    {
        $normalizedLeft = self::normalize($left, allowsDecimal: true, allowZero: true);
        $normalizedRight = self::normalize($right, allowsDecimal: true, allowZero: true);

        $product = bcmul($normalizedLeft, $normalizedRight, self::SCALE * 2);
        [$whole, $fraction6] = explode('.', $product, 2);
        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;

        if (substr($fraction6, self::SCALE) !== str_repeat('0', self::SCALE)) {
            throw new InvalidArgumentException('Resulting base quantity supports at most 3 decimal places.');
        }

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            throw new InvalidArgumentException('Quantity exceeds maximum supported precision.');
        }

        return $whole.'.'.substr($fraction6, 0, self::SCALE);
    }

    /**
     * Compare two signed or zero exact numeric(12,3) quantities (-1, 0, or 1).
     */
    public static function compare(string $left, string $right): int
    {
        return bccomp(
            self::normalizeSignedOrZero($left),
            self::normalizeSignedOrZero($right),
            self::SCALE
        );
    }

    /**
     * Check whether a stored decimal quantity string has a non-zero fractional part.
     */
    public static function hasFraction(string $value): bool
    {
        $normalized = self::normalize($value, allowsDecimal: true, allowZero: true);

        return ! str_ends_with($normalized, '.000');
    }

    /**
     * Format a stored decimal quantity string cleanly for UI display without float math (e.g., "12.000" -> "12", "0.500" -> "0.5").
     */
    public static function formatDisplay(string $value): string
    {
        $normalized = self::normalizeSignedOrZero($value);
        [$whole, $fraction] = explode('.', $normalized, 2);
        $trimmedFraction = rtrim($fraction, '0');

        return $trimmedFraction === '' ? $whole : $whole.'.'.$trimmedFraction;
    }

    private static function normalizeSignedOrZero(string $value): string
    {
        $raw = trim($value);

        if ($raw === '' || ! preg_match('/^([+-])?(\d+)(?:\.(\d+))?$/', $raw, $matches)) {
            throw new InvalidArgumentException('Quantity must be a decimal number.');
        }

        $negative = $matches[1] === '-';
        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fractionRaw = $matches[3] ?? '';

        if (strlen($whole) > self::MAX_WHOLE_DIGITS) {
            throw new InvalidArgumentException('Quantity exceeds maximum supported precision.');
        }

        if (strlen($fractionRaw) > self::SCALE) {
            throw new InvalidArgumentException('Quantity supports at most 3 decimal places.');
        }

        $fraction = str_pad($fractionRaw, self::SCALE, '0');

        if ($whole === '0' && $fraction === '000') {
            return '0.000';
        }

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }
}
