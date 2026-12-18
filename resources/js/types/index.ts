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

export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface CategoryOption {
    id: number;
    name: string;
    parent_id: number | null;
    path_label: string;
}

export interface CategoryRow {
    id: number;
    name: string;
    parent_id: number | null;
    parent_name: string | null;
    depth: number;
    path_label: string;
    children_count: number;
    products_count: number;
}

export interface UnitRow {
    id: number;
    code: string;
    name: string;
    allows_decimal: boolean;
    variants_count: number;
}

export interface ProductRow {
    id: number;
    code: string;
    name: string;
    name_ur: string | null;
    category_id: number;
    category_name: string;
    track_stock: boolean;
    is_active: boolean;
    variants_count: number;
    packs_count: number;
}

export interface VariantPackRow {
    id: number;
    name: string;
    base_quantity: string;
    base_quantity_display: string;
    price_paisa: number;
    price_decimal: string;
    price_formatted: string;
    barcode: string | null;
    is_active: boolean;
}

export interface ProductVariantRow {
    id: number;
    name: string;
    unit_id: number;
    unit_code: string;
    unit_name: string;
    unit_allows_decimal: boolean;
    reorder_level: string;
    reorder_level_display: string;
    is_active: boolean;
    packs: VariantPackRow[];
}

export interface ProductDetail {
    id: number;
    code: string;
    name: string;
    name_ur: string | null;
    category_id: number;
    category_name: string;
    track_stock: boolean;
    is_active: boolean;
}

export interface VendorRow {
    id: number;
    code: string;
    name: string;
    phone: string | null;
    address: string | null;
    is_active: boolean;
}
