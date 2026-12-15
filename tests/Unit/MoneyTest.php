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
