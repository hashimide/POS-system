<?php

use App\Support\Money;

it('AC7: parses integer and decimal PKR strings to exact integer paisa without float drift', function (int|string $input, int $expectedPaisa) {
    expect(Money::parsePkrToPaisa($input))->toBe($expectedPaisa);
})->with([
    'integer zero' => [0, 0],
    'integer fifteen' => [15, 1500],
    'negative integer' => [-5, -500],
    'string zero' => ['0', 0],
    'string zero decimals' => ['0.00', 0],
    'negative zero' => ['-0', 0],
    'negative zero decimals' => ['-0.00', 0],
    'whole string' => ['15', 1500],
    'one decimal digit' => ['15.5', 1550],
    'two decimal digits' => ['15.50', 1550],
    'trimmed whitespace with plus sign' => [' +15.25 ', 1525],
    'float trap 19.99' => ['19.99', 1999],
    'float trap 0.29' => ['0.29', 29],
    'float trap 0.10' => ['0.10', 10],
    'float trap large 99999999.99' => ['99999999.99', 9999999999],
    'float trap negative -0.05' => ['-0.05', -5],
    'comma grouped positive' => ['1,250.75', 125075],
    'comma grouped negative' => ['-1,250.00', -125000],
    'comma grouped million' => ['1,000,000', 100000000],
]);

it('AC7: rejects float inputs, more than two decimals, malformed strings, and overflow', function (mixed $invalidInput) {
    expect(fn (): int => Money::parsePkrToPaisa($invalidInput))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'float 19.99' => [19.99],
    'float zero' => [0.0],
    'float negative' => [-0.05],
    'float 15.5' => [15.5],
    'null value' => [null],
    'boolean true' => [true],
    'array value' => [['15.00']],
    'three decimal places' => ['10.125'],
    'three decimal places small' => ['0.001'],
    'three decimal places negative' => ['-1.999'],
    'empty string' => [''],
    'whitespace only' => ['   '],
    'alphabetic string' => ['abc'],
    'currency prefixed string' => ['Rs 15.00'],
    'trailing decimal point' => ['15.'],
    'leading decimal point' => ['.50'],
    'misplaced commas' => ['1,23.45'],
    'double negative sign' => ['--5'],
    'multiple decimal points' => ['15.5.0'],
    'positive int overflow' => [PHP_INT_MAX],
    'negative int overflow' => [PHP_INT_MIN],
    'positive string overflow' => ['99999999999999999999.99'],
    'negative string overflow' => ['-99999999999999999999.99'],
]);

it('AC7: formats integer paisa to exact two-decimal strings', function (int $paisa, string $expected) {
    expect(Money::formatDecimal($paisa))->toBe($expected);
})->with([
    'zero' => [0, '0.00'],
    'single digit paisa' => [5, '0.05'],
    'fifty paisa' => [50, '0.50'],
    'fifteen rupees' => [1500, '15.00'],
    'one hundred seventy rupees' => [17000, '170.00'],
    'comma magnitude value' => [125075, '1250.75'],
    'negative single digit paisa' => [-5, '-0.05'],
    'negative fifty paisa' => [-50, '-0.50'],
    'negative large value' => [-125075, '-1250.75'],
]);

it('AC7: formats integer paisa to comma-grouped PKR display strings', function (int $paisa, string $expected) {
    expect(Money::formatPkr($paisa))->toBe($expected);
})->with([
    'zero' => [0, 'Rs 0.00'],
    'five paisa' => [5, 'Rs 0.05'],
    'fifteen rupees' => [1500, 'Rs 15.00'],
    'one hundred seventy rupees' => [17000, 'Rs 170.00'],
    'thousands grouping' => [125075, 'Rs 1,250.75'],
    'millions grouping' => [100000000, 'Rs 1,000,000.00'],
    'negative fifty paisa' => [-50, '-Rs 0.50'],
    'negative thousands grouping' => [-125075, '-Rs 1,250.75'],
]);

it('AC2: parses whole integer paisa inputs without float arithmetic', function (int|string $input, bool $allowZero, bool $allowNegative, int $expected) {
    expect(Money::parseWholePaisa($input, allowZero: $allowZero, allowNegative: $allowNegative))->toBe($expected);
})->with([
    'int zero allowed' => [0, true, false, 0],
    'int positive' => [15_000, false, false, 15_000],
    'int max' => [PHP_INT_MAX, false, false, PHP_INT_MAX],
    'int min when negative allowed' => [PHP_INT_MIN, false, true, PHP_INT_MIN],
    'string zero allowed' => ['0', true, false, 0],
    'string leading zeros' => ['000250', false, false, 250],
    'string trimmed plus' => [' +750 ', false, false, 750],
    'string negative when allowed' => ['-450', false, true, -450],
    'string negative zero when allowed' => ['-0', true, true, 0],
    'string max int64' => [(string) PHP_INT_MAX, false, false, PHP_INT_MAX],
    'string min int64' => [(string) PHP_INT_MIN, false, true, PHP_INT_MIN],
]);

it('AC2: rejects floats, booleans, decimals, disallowed zero/negatives, and int64 overflows in parseWholePaisa', function (mixed $invalid, bool $allowZero, bool $allowNegative) {
    expect(fn (): int => Money::parseWholePaisa($invalid, allowZero: $allowZero, allowNegative: $allowNegative))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'float zero' => [0.0, true, true],
    'float positive' => [150.5, true, true],
    'bool true' => [true, true, true],
    'bool false' => [false, true, true],
    'null' => [null, true, true],
    'array' => [['100'], true, true],
    'empty string' => ['', true, true],
    'whitespace string' => ['   ', true, true],
    'decimal string' => ['100.00', true, true],
    'comma grouped string' => ['1,000', true, true],
    'alphabetic string' => ['abc', true, true],
    'zero disallowed int' => [0, false, false],
    'zero disallowed string' => ['000', false, false],
    'negative disallowed int' => [-1, true, false],
    'negative disallowed string' => ['-1', true, false],
    'negative zero disallowed when non-negative' => ['-0', true, false],
    'positive int64 overflow' => ['9223372036854775808', true, true],
    'negative int64 overflow' => ['-9223372036854775809', true, true],
]);

it('AC2: performs exact arbitrary-precision and checked int64 paisa addition and subtraction', function () {
    expect(Money::addPaisa(10_000, '25000', 5_000))->toBe(40_000)
        ->and(Money::subtractPaisa(40_000, '45000'))->toBe(-5_000)
        ->and(Money::subtractPaisa(Money::addExact(PHP_INT_MAX, '500'), '500'))->toBe(PHP_INT_MAX)
        ->and(Money::addPaisa(PHP_INT_MIN, 0))->toBe(PHP_INT_MIN);

    expect(fn (): int => Money::addPaisa(PHP_INT_MAX, 1))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): int => Money::subtractPaisa(PHP_INT_MIN, 1))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): string => Money::addExact('10.50', '1'))
        ->toThrow(InvalidArgumentException::class);
});

it('AC2: multiplies exact quantities by integer paisa prices using half-up rounding without float drift', function (string $quantity, int $unitPricePaisa, int $expected) {
    expect(Money::multiplyQuantityByPaisa($quantity, $unitPricePaisa))->toBe($expected);
})->with([
    'zero quantity' => ['0', 1_500, 0],
    'zero price' => ['3.500', 0, 0],
    'whole quantity' => ['2', 17_000, 34_000],
    'exact half rounds up' => ['0.500', 15, 8],
    'exact even half' => ['0.500', 14, 7],
    'fractional below half rounds down' => ['0.333', 100, 33],
    'fractional at half rounds up' => ['0.335', 100, 34],
    'quarter quantity below half' => ['1.250', 333, 416],
    'quarter quantity above half' => ['1.250', 335, 419],
    'thousandth exact half' => ['0.001', 500, 1],
    'thousandth just below half' => ['0.001', 499, 0],
    'large exact product' => ['100.000', 1_000_000, 100_000_000],
]);

it('AC2: rejects negative prices, invalid quantities, and int64 overflows in multiplyQuantityByPaisa and checks exact discount bps', function () {
    expect(fn (): int => Money::multiplyQuantityByPaisa('1.000', -1))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): int => Money::multiplyQuantityByPaisa('1.0005', 100))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): int => Money::multiplyQuantityByPaisa('2.000', PHP_INT_MAX))
        ->toThrow(InvalidArgumentException::class);

    // Exact basis-point boundary checks (500 bps = 5.00%)
    expect(Money::exceedsDiscountBps(500, 10_000, 500))->toBeFalse()
        ->and(Money::exceedsDiscountBps(501, 10_000, 500))->toBeTrue()
        ->and(Money::exceedsDiscountBps(0, 10_000, 0))->toBeFalse()
        ->and(Money::exceedsDiscountBps(1, 10_000, 0))->toBeTrue()
        ->and(Money::exceedsDiscountBps(10_000, 10_000, 10_000))->toBeFalse()
        // Floor check: 5% of 999 paisa = 49.95 -> max 49 paisa allowed, 50 exceeds cap
        ->and(Money::exceedsDiscountBps(49, 999, 500))->toBeFalse()
        ->and(Money::exceedsDiscountBps(50, 999, 500))->toBeTrue()
        // Huge values near PHP_INT_MAX never overflow intermediate multiplication
        ->and(Money::exceedsDiscountBps(PHP_INT_MAX, PHP_INT_MAX, 10_000))->toBeFalse();

    expect(fn (): bool => Money::exceedsDiscountBps(0, 100, 10_001))
        ->toThrow(InvalidArgumentException::class);
});

it('AC5: parses percentage strings and integers into exact basis points without float drift', function (int|string $input, int $expectedBps) {
    expect(Money::parsePercentToBps($input))->toBe($expectedBps);
})->with([
    'integer zero' => [0, 0],
    'integer five' => [5, 500],
    'integer hundred' => [100, 10_000],
    'string zero' => ['0', 0],
    'string zero decimals' => ['0.00', 0],
    'string whole' => ['5', 500],
    'string one decimal' => ['5.5', 550],
    'string two decimals' => ['12.75', 1_275],
    'float trap 19.99' => ['19.99', 1_999],
    'float trap 0.29' => ['0.29', 29],
    'trimmed whitespace' => ['  7.05  ', 705],
    'leading zeros' => ['005.25', 525],
    'exact max 100.00' => ['100.00', 10_000],
]);

it('AC5: rejects floats, negatives, >100, >2 decimals, and malformed inputs in parsePercentToBps', function (mixed $invalid) {
    expect(fn (): int => Money::parsePercentToBps($invalid))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'float' => [5.25],
    'float zero' => [0.0],
    'bool' => [true],
    'null' => [null],
    'negative int' => [-1],
    'over 100 int' => [101],
    'negative string' => ['-5'],
    'plus sign string' => ['+5'],
    'over 100 string' => ['100.01'],
    'three decimals' => ['5.125'],
    'empty string' => [''],
    'whitespace' => ['   '],
    'percent symbol' => ['5%'],
    'trailing dot' => ['5.'],
    'leading dot' => ['.5'],
    'alphabetic' => ['abc'],
]);

it('AC5: formats integer basis points as exact two-decimal percentage strings', function (int $bps, string $expected) {
    expect(Money::formatBpsAsPercent($bps))->toBe($expected);
})->with([
    'zero' => [0, '0.00'],
    'one bp' => [1, '0.01'],
    'five percent' => [500, '5.00'],
    'twelve seventy five' => [1_275, '12.75'],
    'hundred percent' => [10_000, '100.00'],
]);

it('AC5: rejects out-of-range basis points in formatBpsAsPercent', function (int $invalidBps) {
    expect(fn (): string => Money::formatBpsAsPercent($invalidBps))
        ->toThrow(InvalidArgumentException::class);
})->with([-1, 10_001]);
