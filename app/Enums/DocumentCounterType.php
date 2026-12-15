<?php

namespace App\Enums;

use InvalidArgumentException;

enum DocumentCounterType: string
{
    case Grn = 'grn';
    case Receipt = 'receipt';

    public function prefix(): string
    {
        return match ($this) {
            self::Grn => 'GRN-',
            self::Receipt => 'RCP-',
        };
    }

    public function format(int $number): string
    {
        if ($number < 1) {
            throw new InvalidArgumentException('Document counter number must be at least 1.');
        }

        return $this->prefix().str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}
