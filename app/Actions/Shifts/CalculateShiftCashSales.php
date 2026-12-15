<?php

namespace App\Actions\Shifts;

use App\Models\Shift;

class CalculateShiftCashSales
{
    /**
     * Return the exact integer paisa string of completed cash sales for the given shift.
     * Wired to cash payments in phase-4b-checkout.
     */
    public function execute(Shift $shift): string
    {
        return '0';
    }
}
