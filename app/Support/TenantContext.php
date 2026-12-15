<?php

namespace App\Support;

use App\Models\Tenant;

class TenantContext
{
    private ?int $tenantId = null;

    public function set(int|Tenant $tenant): void
    {
        $this->tenantId = $tenant instanceof Tenant ? (int) $tenant->getKey() : $tenant;
    }

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function check(): bool
    {
        return $this->tenantId !== null;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }

    /**
     * Execute a callback within the given tenant context and restore the prior state afterwards.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runFor(int|Tenant $tenant, callable $callback): mixed
    {
        $previousTenantId = $this->tenantId;
        $this->set($tenant);

        try {
            return $callback();
        } finally {
            $this->tenantId = $previousTenantId;
        }
    }
}
