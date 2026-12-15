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
     * Check whether a stored decimal quantity string has a non-zero fractional part.
     */
    public static function hasFraction(string $value): bool
    {
        $normalized = self::normalize($value, allowsDecimal: true, allowZero: true);

        return ! str_ends_with($normalized, '.000');
    }
}
