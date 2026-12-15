<?php

namespace App\Actions\Catalog;

use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateUnit
{
    /**
     * Create a new unit of measure inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): Unit
    {
        Gate::forUser($actor)->authorize('create', Unit::class);

        $normalized = $input;

        if (is_string($normalized['code'] ?? null)) {
            $normalized['code'] = mb_strtolower(trim($normalized['code']), 'UTF-8');
        }

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['allows_decimal'] ?? null) && trim($normalized['allows_decimal']) === '') {
            $normalized['allows_decimal'] = null;
        }

        $validated = Validator::make($normalized, [
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:100'],
            'allows_decimal' => ['nullable', 'boolean'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated): Unit {
            return DB::transaction(function () use ($actor, $validated): Unit {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $duplicateExists = Unit::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('code', $validated['code'])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'code' => __('messages.duplicate_unit_code'),
                    ]);
                }

                $unit = new Unit;
                $unit->tenant_id = $actor->tenant_id;
                $unit->code = $validated['code'];
                $unit->name = $validated['name'];
                $unit->allows_decimal = (bool) ($validated['allows_decimal'] ?? false);
                $unit->save();

                return $unit->refresh();
            });
        });
    }
}
