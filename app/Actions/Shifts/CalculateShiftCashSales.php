<?php

namespace App\Actions\Shifts;

use App\Enums\PaymentMethod;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;

class CalculateShiftCashSales
{
    /**
     * Return the exact integer paisa string of completed cash sales (net of change) for the given shift.
     */
    public function execute(Shift $shift): string
    {
        $total = DB::table('payments')
            ->join('sales', function ($join): void {
                $join->on('sales.tenant_id', '=', 'payments.tenant_id')
                    ->on('sales.id', '=', 'payments.sale_id');
            })
            ->where('sales.tenant_id', $shift->tenant_id)
            ->where('sales.branch_id', $shift->branch_id)
            ->where('sales.shift_id', $shift->getKey())
            ->where('payments.method', PaymentMethod::Cash->value)
            ->selectRaw('COALESCE(SUM(payments.amount_paisa), 0)::text AS cash_sales_paisa')
            ->value('cash_sales_paisa');

        return (string) ($total ?? '0');
    }
}
