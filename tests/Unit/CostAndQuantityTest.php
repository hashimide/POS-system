<?php

use App\Enums\DocumentCounterType;
use App\Support\Cost;
use App\Support\Quantity;

it('AC2: normalizes valid integer and decimal cost inputs to exact 4-decimal strings', function (int|string $input, string $expected) {
    expect(Cost::normalize($input))->toBe($expected);
})->with([
    'integer zero' => [0, '0.0000'],
    'integer ten' => [10, '10.0000'],
    'string zero' => ['0', '0.0000'],
    'leading zeros with one decimal' => ['00010.5', '10.5000'],
    'trimmed four decimals' => [' 288.1234 ', '288.1234'],
    'maximum numeric(14,4) value' => ['9999999999.9999', '9999999999.9999'],
]);

it('AC2: rejects float, negative, malformed, and out-of-range cost inputs', function (mixed $invalid) {
    expect(fn (): string => Cost::normalize($invalid))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'float positive' => [10.5],
    'float zero' => [0.0],
    'float negative' => [-1.25],
    'negative integer' => [-1],
    'negative decimal string' => ['-0.0001'],
    'negative zero string' => ['-0'],
    'plus sign prefix' => ['+10.00'],
    'five decimal places' => ['10.12345'],
    'eleven whole digits' => ['10000000000.0000'],
    'empty string' => [''],
    'whitespace only' => ['   '],
    'alphabetic' => ['abc'],
    'currency prefixed' => ['Rs 10.00'],
    'leading dot' => ['.50'],
    'trailing dot' => ['10.'],
    'null value' => [null],
    'boolean true' => [true],
    'array value' => [['10.00']],
]);

it('AC2 & AC3: calculates server-side lineTotalPaisa with exact half-up rounding', function (string $quantity, string $unitCost, int $expectedPaisa) {
    expect(Cost::lineTotalPaisa($quantity, $unitCost))->toBe($expectedPaisa);
})->with([
    'roadmap example 2 boxes @ 288.0000' => ['2.000', '288.0000', 57600],
    'non-divisible 1 box @ 250.0000' => ['1.000', '250.0000', 25000],
    'zero-cost bonus line' => ['10.000', '0.0000', 0],
    'decimal kg 0.333 @ 100.0000' => ['0.333', '100.0000', 3330],
    'decimal kg 0.125 @ 10.0000' => ['0.125', '10.0000', 125],
    'exact half paisa rounds up (0.0050 PKR)' => ['1.000', '0.0050', 1],
    'just below half paisa rounds down (0.0049 PKR)' => ['1.000', '0.0049', 0],
    'fractional qty midpoint 0.001 @ 5.0000' => ['0.001', '5.0000', 1],
    'fractional qty below midpoint 0.001 @ 4.9999' => ['0.001', '4.9999', 0],
    'exact half paisa on multi-unit line' => ['3.000', '0.0017', 1],
]);

it('AC2: rejects lineTotalPaisa overflow beyond 64-bit integer paisa range', function () {
    expect(fn (): int => Cost::lineTotalPaisa('999999999.000', '9999999999.0000'))
        ->toThrow(InvalidArgumentException::class);
});

it('AC3: computes 4-decimal half-up weighted average cost across roadmap, rounding, bonus, and reset cases', function (
    string $existingQty,
    string $existingAvgCost,
    string $incomingBaseQty,
    string $incomingTotalCost,
    string $expectedAverageCost,
) {
    expect(Cost::weightedAverage($existingQty, $existingAvgCost, $incomingBaseQty, $incomingTotalCost))
        ->toBe($expectedAverageCost);
})->with([
    'roadmap example 100@10 + 48@576' => ['100.000', '10.0000', '48.000', '576.0000000', '10.6486'],
    'non-divisible initial 1 box of 24 @ 250' => ['0.000', '0.0000', '24.000', '250.0000000', '10.4167'],
    'exact 5th-decimal midpoint rounds half-up (0.12345 -> 0.1235)' => ['0.000', '0.0000', '2.000', '0.2469000', '0.1235'],
    'just below 5th-decimal midpoint rounds down (0.123449 -> 0.1234)' => ['0.000', '0.0000', '10.000', '1.2344900', '0.1234'],
    'blended exact 5th-decimal midpoint rounds half-up' => ['1.000', '10.0001', '1.000', '10.0002000', '10.0002'],
    'zero-cost bonus stock dilutes average cost (100@10 + 10@0 -> 9.0909)' => ['100.000', '10.0000', '10.000', '0.0000000', '9.0909'],
    'depleted stock resets average cost cleanly ignoring stale prior average' => ['0.000', '10.0000', '20.000', '300.0000000', '15.0000'],
    'multi-line aggregated 54 pcs @ 636 total' => ['0.000', '0.0000', '54.000', '636.0000000', '11.7778'],
]);

it('AC3: rejects invalid weightedAverage inputs and precision overflow', function () {
    expect(fn (): string => Cost::weightedAverage('10.000', '5.0000', '0.000', '10.0000000'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): string => Cost::weightedAverage('0.000', '0.0000', '0.001', '1000000000.0000000'))
        ->toThrow(InvalidArgumentException::class);
});

it('AC5: normalizes valid signed non-zero quantities for whole and decimal units', function (int|string $input, bool $allowsDecimal, string $expected) {
    expect(Quantity::normalizeSigned($input, $allowsDecimal))->toBe($expected);
})->with([
    'positive int whole' => [5, false, '5.000'],
    'negative int whole' => [-5, false, '-5.000'],
    'plus prefixed string' => [' +12 ', false, '12.000'],
    'negative decimal string' => [' -12.5 ', true, '-12.500'],
    'smallest positive decimal' => ['0.001', true, '0.001'],
    'smallest negative decimal' => ['-0.001', true, '-0.001'],
    'whole with zero decimals on whole unit' => ['-4.000', false, '-4.000'],
    'max positive numeric(12,3)' => ['999999999.999', true, '999999999.999'],
    'max negative numeric(12,3)' => ['-999999999.999', true, '-999999999.999'],
]);

it('AC5: rejects zero, float, invalid-decimal, and overflowing signed quantities', function (mixed $invalid, bool $allowsDecimal) {
    expect(fn (): string => Quantity::normalizeSigned($invalid, $allowsDecimal))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'integer zero' => [0, true],
    'string zero' => ['0', true],
    'zero decimal string' => ['0.000', true],
    'negative zero string' => ['-0.000', true],
    'plus zero string' => ['+0', true],
    'positive float' => [1.5, true],
    'negative float' => [-2.25, true],
    'zero float' => [0.0, true],
    'fraction on whole unit positive' => ['0.500', false],
    'fraction on whole unit negative' => ['-1.250', false],
    'four decimal places' => ['1.1234', true],
    'ten whole digits positive' => ['1000000000', true],
    'ten whole digits negative' => ['-1000000000', true],
    'empty string' => ['', true],
    'double negative' => ['--1', true],
    'alphabetic' => ['abc', true],
    'null value' => [null, true],
    'boolean false' => [false, true],
    'array value' => [['1'], true],
]);

it('AC2 & AC5: rejects float inputs on Quantity::normalize', function (float $floatValue) {
    expect(fn (): string => Quantity::normalize($floatValue, allowsDecimal: true, allowZero: true))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'positive float' => [2.5],
    'zero float' => [0.0],
    'small float' => [0.001],
]);

it('AC2 & AC5: performs exact Quantity add, multiplyExact, and compare with overflow and truncation guards', function () {
    expect(Quantity::add('100.000', '48.000'))->toBe('148.000')
        ->and(Quantity::add('10.000', '-10.000'))->toBe('0.000')
        ->and(Quantity::add('10.000', '-10.001', allowNegative: true))->toBe('-0.001')
        ->and(Quantity::multiplyExact('2.000', '24.000'))->toBe('48.000')
        ->and(Quantity::multiplyExact('0.500', '0.500'))->toBe('0.250')
        ->and(Quantity::multiplyExact('2.000', '0.125'))->toBe('0.250')
        ->and(Quantity::compare('1.000', '1.000'))->toBe(0)
        ->and(Quantity::compare('0.999', '1.000'))->toBe(-1)
        ->and(Quantity::compare('1.001', '1.000'))->toBe(1)
        ->and(Quantity::compare('-0.001', '0.000'))->toBe(-1);

    // Negative result blocked by default
    expect(fn (): string => Quantity::add('10.000', '-10.001'))
        ->toThrow(InvalidArgumentException::class);

    // Addition overflow past 9 whole digits
    expect(fn (): string => Quantity::add('999999999.999', '0.001'))
        ->toThrow(InvalidArgumentException::class);

    // Multiplication producing >3 decimal digits (0.250 * 0.250 = 0.0625) rejected instead of truncated
    expect(fn (): string => Quantity::multiplyExact('0.250', '0.250'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): string => Quantity::multiplyExact('0.100', '0.001'))
        ->toThrow(InvalidArgumentException::class);

    // Multiplication overflow past 9 whole digits
    expect(fn (): string => Quantity::multiplyExact('1000000.000', '1000.000'))
        ->toThrow(InvalidArgumentException::class);
});

it('AC3 & AC4: formats DocumentCounterType numbers with 6-digit padding, natural expansion, and <1 rejection', function () {
    expect(DocumentCounterType::Grn->format(1))->toBe('GRN-000001')
        ->and(DocumentCounterType::Grn->format(42))->toBe('GRN-000042')
        ->and(DocumentCounterType::Grn->format(999999))->toBe('GRN-999999')
        ->and(DocumentCounterType::Grn->format(1000000))->toBe('GRN-1000000')
        ->and(DocumentCounterType::Receipt->format(1))->toBe('RCP-000001')
        ->and(DocumentCounterType::Receipt->format(1234567))->toBe('RCP-1234567');

    expect(fn (): string => DocumentCounterType::Grn->format(0))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): string => DocumentCounterType::Grn->format(-5))
        ->toThrow(InvalidArgumentException::class);
});

it('AC6: formats decimal quantities cleanly for UI display without float conversion', function (string $input, string $expected) {
    expect(Quantity::formatDisplay($input))->toBe($expected);
})->with([
    'zero' => ['0.000', '0'],
    'whole single' => ['1.000', '1'],
    'whole dozen' => ['12.000', '12'],
    'whole box' => ['24.000', '24'],
    'half' => ['0.500', '0.5'],
    'quarter' => ['1.250', '1.25'],
    'three decimals' => ['0.125', '0.125'],
    'negative zero' => ['-0.000', '0'],
    'negative decimal' => ['-2.500', '-2.5'],
    'max precision' => ['999999999.999', '999999999.999'],
]);
