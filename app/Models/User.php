<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Models\Scopes\TenantScope;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope(failClosed: false));
    }

    /**
     * Start a query on users without the tenant scope.
     *
     * @return Builder<static>
     */
    public static function withoutTenantScope(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the tenant that owns this user.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Get the branch assigned to this user (nullable for shop owners).
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the shifts opened by this user.
     *
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /**
     * Get the shifts closed by this user.
     *
     * @return HasMany<Shift, $this>
     */
    public function closedShifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'closed_by');
    }

    /**
     * Get the cash movements recorded by this user.
     *
     * @return HasMany<CashMovement, $this>
     */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    /**
     * Get the sales completed by this user.
     *
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function hasActiveAccess(): bool
    {
        return $this->isActive() && ($this->tenant?->isActive() ?? false);
    }

    public function belongsToTenant(Tenant|int|null $tenant): bool
    {
        if ($this->tenant_id === null || $tenant === null) {
            return false;
        }

        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        if ($tenantId === null) {
            return false;
        }

        return (int) $this->tenant_id === (int) $tenantId;
    }

    public function isOwner(): bool
    {
        return $this->role === UserRole::ShopOwner;
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::Manager;
    }

    public function isCashier(): bool
    {
        return $this->role === UserRole::Cashier;
    }

    public function canAccessBranch(Branch|int $branch): bool
    {
        if (! $this->hasActiveAccess()) {
            return false;
        }

        if ($branch instanceof Branch) {
            if (! $this->belongsToTenant($branch->tenant_id)) {
                return false;
            }

            return $this->isOwner() || ($this->branch_id !== null && (int) $this->branch_id === (int) $branch->getKey());
        }

        if ($this->isOwner()) {
            return Branch::withoutTenantScope()
                ->where('id', $branch)
                ->where('tenant_id', $this->tenant_id)
                ->exists();
        }

        return $this->branch_id !== null && (int) $this->branch_id === $branch;
    }

    public function canManageStaff(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canManageStaff() === true;
    }

    public function canManageBranches(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canManageBranches() === true;
    }

    public function canManageShopSettings(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canManageShopSettings() === true;
    }

    public function canManageCatalog(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canManageCatalog() === true;
    }

    public function canManageVendors(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canManageVendors() === true;
    }

    public function canManageStock(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canManageStock() === true;
    }

    public function canViewCostsAndProfit(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canViewCostsAndProfit() === true;
    }

    public function canOverrideCashierDiscount(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canOverrideCashierDiscount() === true;
    }

    public function canViewAllBranchReports(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canViewAllBranchReports() === true;
    }

    public function canViewBranchReports(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canViewBranchReports() === true;
    }

    public function canSell(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canSell() === true;
    }

    public function canManageOwnShift(): bool
    {
        return $this->hasActiveAccess() && $this->role?->canManageOwnShift() === true;
    }
}
