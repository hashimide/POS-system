<?php

namespace App\Actions\Vendors;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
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

        $validated = Validator::make($normalized, [
            'code' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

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
    }

    private function generateNextCode(int $tenantId): string
    {
        $prefixLength = strlen(self::CODE_PREFIX);
        $existingCodes = Vendor::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->whereRaw("code ~ '^VND-[0-9]{1,15}$'")
            ->pluck('code');

        $highest = 0;

        foreach ($existingCodes as $existingCode) {
            $number = (int) substr((string) $existingCode, $prefixLength);

            if ($number > $highest) {
                $highest = $number;
            }
        }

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
