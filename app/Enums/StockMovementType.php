<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Grn = 'grn';
    case Adjustment = 'adjustment';
    case Sale = 'sale';
}
