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

    private static function compareUnsignedDigitStrings(string $left, string $right): int
    {
        $lengthDiff = strlen($left) <=> strlen($right);

        if ($lengthDiff !== 0) {
            return $lengthDiff;
        }

        return strcmp($left, $right);
    }
}
