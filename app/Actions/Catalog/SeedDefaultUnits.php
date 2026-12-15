<?php

namespace App\Actions\Catalog;

use App\Models\Tenant;
use App\Models\Unit;
use App\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SeedDefaultUnits
{
    /**
     * Standard base units provisioned for a shop tenant.
     *
     * @var list<array{code: string, name: string, allows_decimal: bool}>
     */
    private const array STANDARD_UNITS = [
        ['code' => 'pcs', 'name' => 'Pieces', 'allows_decimal' => false],
        ['code' => 'dozen', 'name' => 'Dozen', 'allows_decimal' => false],
        ['code' => 'kg', 'name' => 'Kilogram', 'allows_decimal' => true],
        ['code' => 'g', 'name' => 'Gram', 'allows_decimal' => true],
        ['code' => 'l', 'name' => 'Liter', 'allows_decimal' => true],
    ];

    /**
     * Idempotently seed the 5 standard base units for the given tenant without overwriting existing ones.
     *
     * @return Collection<int, Unit>
     */
    public function execute(Tenant $tenant): Collection
    {
        return app(TenantContext::class)->runFor($tenant, function () use ($tenant): Collection {
            return DB::transaction(function () use ($tenant): Collection {
                Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

                $units = collect();

                foreach (self::STANDARD_UNITS as $definition) {
                    $existing = Unit::withoutTenantScope()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('code', $definition['code'])
                        ->first();

                    if ($existing !== null) {
                        $units->push($existing);

                        continue;
                    }

                    $unit = new Unit;
                    $unit->tenant_id = $tenant->getKey();
                    $unit->code = $definition['code'];
                    $unit->name = $definition['name'];
                    $unit->allows_decimal = $definition['allows_decimal'];
                    $unit->save();

                    $units->push($unit->refresh());
                }

                return $units;
            });
        });
    }
}
