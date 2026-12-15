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

class UpdateVendor
{
    /**
     * Update an existing vendor inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Vendor $vendor, array $input): Vendor
    {
        Gate::forUser($actor)->authorize('update', $vendor);

        $normalized = $input;

        if (is_string($normalized['name'] ?? null)) {
            $normalized['name'] = trim($normalized['name']);
        }

        if (is_string($normalized['code'] ?? null)) {
            $normalized['code'] = mb_strtoupper(trim($normalized['code']), 'UTF-8');
        }

        if (array_key_exists('phone', $normalized) && is_string($normalized['phone'])) {
            $trimmedPhone = trim($normalized['phone']);
            $normalized['phone'] = $trimmedPhone === '' ? null : $trimmedPhone;
        }

        if (array_key_exists('address', $normalized) && is_string($normalized['address'])) {
            $trimmedAddress = trim($normalized['address']);
            $normalized['address'] = $trimmedAddress === '' ? null : $trimmedAddress;
        }

        if (is_string($normalized['is_active'] ?? null) && trim($normalized['is_active']) === '') {
            $normalized['is_active'] = null;
        }

        $validated = Validator::make($normalized, [
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $vendor, $validated, $normalized): Vendor {
            return DB::transaction(function () use ($actor, $vendor, $validated, $normalized): Vendor {
                Tenant::query()->whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();

                $freshVendor = Vendor::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($vendor->getKey())
                    ->firstOrFail();

                $duplicateExists = Vendor::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKeyNot($freshVendor->getKey())
                    ->where('code', $validated['code'])
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'code' => __('messages.duplicate_vendor_code'),
                    ]);
                }

                $freshVendor->code = $validated['code'];
                $freshVendor->name = $validated['name'];

                if (array_key_exists('phone', $normalized)) {
                    $freshVendor->phone = $validated['phone'];
                }

                if (array_key_exists('address', $normalized)) {
                    $freshVendor->address = $validated['address'];
                }

                if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
                    $freshVendor->is_active = (bool) $validated['is_active'];
                }

                $freshVendor->save();

                return $freshVendor->refresh();
            });
        });
    }
}
