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

export interface PosBranchOption {
    id: number;
    name: string;
    timezone?: string;
    is_active?: boolean;
}

export type CashMovementDirection = 'in' | 'out';

export interface CashMovementRow {
    id: number;
    direction: CashMovementDirection;
    amount_paisa: number;
    amount_formatted: string;
    reason: string;
    user_id: number;
    user_name: string;
    created_at: string;
    created_at_display: string;
}

export type ShiftStatus = 'open' | 'closed';

export interface ShiftRow {
    id: number;
    branch_id: number;
    branch_name: string;
    user_id: number;
    cashier_name: string;
    closed_by: number | null;
    closed_by_name: string | null;
    status: ShiftStatus;
    opened_at: string;
    opened_at_display: string;
    closed_at: string | null;
    closed_at_display: string | null;
    opening_cash_paisa: number;
    opening_cash_formatted: string;
    cash_sales_paisa: number;
    cash_sales_formatted: string;
    cash_in_paisa: number;
    cash_in_formatted: string;
    cash_out_paisa: number;
    cash_out_formatted: string;
    expected_cash_paisa: number;
    expected_cash_formatted: string;
    counted_cash_paisa: number | null;
    counted_cash_formatted: string | null;
    variance_paisa: number | null;
    variance_formatted: string | null;
    note: string | null;
    can_manage: boolean;
}

export interface ShiftDetail extends ShiftRow {
    cash_movements: CashMovementRow[];
}

export interface CheckoutPackOption {
    id: number;
    variant_id: number;
    product_id: number;
    product_code: string;
    product_name: string;
    product_name_ur: string | null;
    variant_name: string;
    pack_name: string;
    base_quantity: string;
    base_quantity_display: string;
    price_paisa: number;
    price_decimal: string;
    price_formatted: string;
    barcode: string | null;
    unit_code: string;
    allows_decimal: boolean;
    track_stock: boolean;
    available_stock: string | null;
    available_stock_display: string | null;
}

export interface SaleItemRow {
    id: number;
    variant_id: number;
    variant_pack_id: number;
    product_name: string;
    variant_name: string;
    pack_name: string;
    base_quantity_per_pack: string;
    base_quantity_per_pack_display: string;
    quantity: string;
    quantity_display: string;
    unit_price_paisa: number;
    unit_price_formatted: string;
    discount_paisa: number;
    discount_formatted: string;
    line_total_paisa: number;
    line_total_formatted: string;
}

export interface SalePaymentRow {
    id: number;
    method: 'cash';
    amount_paisa: number;
    amount_formatted: string;
    tendered_paisa: number;
    tendered_formatted: string;
    change_paisa: number;
    change_formatted: string;
}

export interface SaleRow {
    id: number;
    branch_id: number;
    branch_name: string;
    shift_id: number;
    user_id: number;
    cashier_name: string;
    receipt_no: string;
    subtotal_paisa: number;
    subtotal_formatted: string;
    discount_paisa: number;
    discount_formatted: string;
    total_paisa: number;
    total_formatted: string;
    items_count: number;
    tendered_formatted: string | null;
    change_formatted: string | null;
    created_at: string;
    created_at_display: string;
}

export interface ReceiptDetail {
    id: number;
    receipt_no: string;
    shift_id: number;
    branch: {
        id: number;
        name: string;
        address: string | null;
        timezone: string;
        receipt_header: string | null;
        receipt_footer: string | null;
    };
    cashier_name: string;
    subtotal_paisa: number;
    subtotal_formatted: string;
    discount_paisa: number;
    discount_formatted: string;
    total_paisa: number;
    total_formatted: string;
    created_at: string;
    created_at_display: string;
    items: SaleItemRow[];
    payment: SalePaymentRow | null;
}
