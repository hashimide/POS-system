<?php

namespace App\Actions\DocumentCounters;

use App\Enums\DocumentCounterType;
use App\Models\DocumentCounter;
use Illuminate\Support\Facades\DB;
use LogicException;

class NextDocumentNumber
{
    /**
     * Atomically allocate the next gap-free per-branch document number inside an open DB transaction.
     */
    public function execute(int $tenantId, int $branchId, DocumentCounterType $type): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('NextDocumentNumber must run inside an active database transaction.');
        }

        $now = now();

        DB::table('document_counters')->insertOrIgnore([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'type' => $type->value,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $counter = DocumentCounter::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('type', $type->value)
            ->lockForUpdate()
            ->firstOrFail();

        $nextNumber = ((int) $counter->last_number) + 1;
        $counter->last_number = $nextNumber;
        $counter->save();

        return $type->format($nextNumber);
    }
}
