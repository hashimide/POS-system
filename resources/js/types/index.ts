import { LucideIcon } from 'lucide-react';

export type UserRole = 'shop_owner' | 'manager' | 'cashier';

export type TenantStatus = 'active' | 'suspended';

export interface Auth {
    user: User | null;
}

export interface TenantSummary {
    id: number;
    name: string;
    status: TenantStatus;
    cashier_max_discount_bps: number;
    cashier_max_discount_percent: string;
}

export interface BranchSummary {
    id: number;
    name: string;
    timezone: string;
    is_active: boolean;
}

export interface UserCapabilities {
    canManageShopSettings: boolean;
    canManageBranches: boolean;
    canManageStaff: boolean;
    canManageCatalog: boolean;
    canManageVendors: boolean;
    canManageStock: boolean;
    canViewCostsAndProfit: boolean;
    canOverrideCashierDiscount: boolean;
    canViewBranchReports: boolean;
    canViewAllBranchReports: boolean;
    canSell: boolean;
    canManageOwnShift: boolean;
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    auth: Auth;
    tenant: TenantSummary | null;
    activeBranch: BranchSummary | null;
    capabilities: UserCapabilities | null;
    flash: FlashMessages;
    locale: string;
    translations: Record<string, string>;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    role: UserRole;
    branch_id: number | null;
    is_active: boolean;
}
