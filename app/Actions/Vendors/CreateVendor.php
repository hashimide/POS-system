<?php

namespace App\Actions\Vendors;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateVendor
{
    private const string CODE_PREFIX = 'VND-';

    /**
     * Create a new vendor inside the actor's tenant, auto-generating a code when omitted.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): Vendor
    {
        Gate::forUser($actor)->authorize('create', Vendor::class);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['code'] ?? null)) {
            $trimmedCode = mb_strtoupper(trim($normalized['code']), 'UTF-8');
            $normalized['code'] = $trimmedCode === '' ? null : $trimmedCode;
        }

        if (is_string($normalized['phone'] ?? null)) {
            $trimmedPhone = trim($normalized['phone']);
            $normalized['phone'] = $trimmedPhone === '' ? null : $trimmedPhone;
        }

        if (is_string($normalized['address'] ?? null)) {
            $trimmedAddress = trim($normalized['address']);
            $normalized['address'] = $trimmedAddress === '' ? null : $trimmedAddress;
        }

        if (is_string($normalized['is_active'] ?? null) && trim($normalized['is_active']) === '') {
            $normalized['is_active'] = null;
        }

        $validated = Validator::make($normalized, [
            'code' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated): Vendor {
            return DB::transaction(function () use ($actor, $validated): Vendor {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $code = $validated['code'] ?? null;

                if ($code !== null) {
                    $duplicateExists = Vendor::withoutTenantScope()
                        ->where('tenant_id', $actor->tenant_id)
                        ->where('code', $code)
                        ->exists();

                    if ($duplicateExists) {
                        throw ValidationException::withMessages([
                            'code' => __('messages.duplicate_vendor_code'),
                        ]);
                    }
                } else {
                    $code = $this->generateNextCode($actor->tenant_id);
                }

                $vendor = new Vendor;
                $vendor->tenant_id = $actor->tenant_id;
                $vendor->code = $code;
                $vendor->name = $validated['name'];
                $vendor->phone = $validated['phone'] ?? null;
                $vendor->address = $validated['address'] ?? null;
                $vendor->is_active = (bool) ($validated['is_active'] ?? true);
                $vendor->save();

                return $vendor->refresh();
            });
        });
    }

    private function generateNextCode(int $tenantId): string
    {
        $highest = (int) (Vendor::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->whereRaw("code ~ '^VND-[0-9]{1,18}$'")
            ->selectRaw('MAX(CASE WHEN CAST(substring(code FROM 5) AS bigint) <= 900000000000000000 THEN CAST(substring(code FROM 5) AS bigint) END) AS max_num')
            ->value('max_num') ?? 0);

        $next = $highest + 1;

        do {
            $candidate = sprintf('%s%04d', self::CODE_PREFIX, $next);
            $exists = Vendor::withoutTenantScope()
                ->where('tenant_id', $tenantId)
                ->where('code', $candidate)
                ->exists();

            if (! $exists) {
                return $candidate;
            }

            $next++;
        } while (true);
    }
}
