<?php

namespace Database\Factories;

use App\Enums\GoodsReceiptStatus;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoodsReceipt>
 */
class GoodsReceiptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'branch_id' => fn (array $attributes) => Branch::factory()->forTenant($attributes['tenant_id']),
            'vendor_id' => fn (array $attributes) => Vendor::factory()->forTenant($attributes['tenant_id']),
            'grn_no' => null,
            'vendor_invoice_no' => null,
            'received_on' => now()->toDateString(),
            'status' => GoodsReceiptStatus::Draft,
            'posted_by' => null,
            'posted_at' => null,
        ];
    }

    public function forTenant(Tenant|int $tenant): static
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        return $this->state(fn (): array => [
            'tenant_id' => $tenantId,
        ]);
    }

    public function forBranch(Branch $branch): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $branch->tenant_id,
            'branch_id' => $branch->getKey(),
        ]);
    }

    public function forVendor(Vendor $vendor): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $vendor->tenant_id,
            'vendor_id' => $vendor->getKey(),
        ]);
    }

    public function posted(User $actor, string $grnNo = 'GRN-000001'): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $actor->tenant_id,
            'status' => GoodsReceiptStatus::Posted,
            'grn_no' => $grnNo,
            'posted_by' => $actor->getKey(),
            'posted_at' => now(),
        ]);
    }
}
