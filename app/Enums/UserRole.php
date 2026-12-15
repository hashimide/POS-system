<?php

namespace App\Enums;

enum UserRole: string
{
    case ShopOwner = 'shop_owner';
    case Manager = 'manager';
    case Cashier = 'cashier';

    public function requiresBranch(): bool
    {
        return $this !== self::ShopOwner;
    }

    public function canManageStaff(): bool
    {
        return $this === self::ShopOwner;
    }

    public function canManageBranches(): bool
    {
        return $this === self::ShopOwner;
    }

    public function canManageShopSettings(): bool
    {
        return $this === self::ShopOwner;
    }

    public function canManageCatalog(): bool
    {
        return in_array($this, [self::ShopOwner, self::Manager], true);
    }

    public function canManageVendors(): bool
    {
        return in_array($this, [self::ShopOwner, self::Manager], true);
    }

    public function canManageStock(): bool
    {
        return in_array($this, [self::ShopOwner, self::Manager], true);
    }

    public function canViewCostsAndProfit(): bool
    {
        return in_array($this, [self::ShopOwner, self::Manager], true);
    }

    public function canOverrideCashierDiscount(): bool
    {
        return in_array($this, [self::ShopOwner, self::Manager], true);
    }

    public function canViewAllBranchReports(): bool
    {
        return $this === self::ShopOwner;
    }

    public function canViewBranchReports(): bool
    {
        return in_array($this, [self::ShopOwner, self::Manager], true);
    }

    public function canSell(): bool
    {
        return true;
    }

    public function canManageOwnShift(): bool
    {
        return true;
    }
}
