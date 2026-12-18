import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTranslations } from '@/hooks/use-translations';
import { type NavGroup, type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Building2, ClipboardList, Clock, FolderTree, LayoutGrid, Package, ReceiptText, Ruler, ShoppingCart, SlidersHorizontal, Truck, Users, Warehouse } from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { capabilities } = usePage<SharedData>().props;
    const { t } = useTranslations();

    const posItems: NavItem[] = [
        {
            title: t('dashboard', 'Dashboard'),
            url: '/dashboard',
            icon: LayoutGrid,
        },
    ];

    if (capabilities?.canSell) {
        posItems.push({
            title: t('nav_checkout', 'Checkout'),
            url: '/pos/checkout',
            icon: ShoppingCart,
        });
    }

    if (capabilities?.canManageOwnShift) {
        posItems.push({
            title: t('nav_shifts', 'Shifts'),
            url: '/pos/shifts',
            icon: Clock,
        });
    }

    if (capabilities?.canSell) {
        posItems.push({
            title: t('nav_sales', 'Sales & Receipts'),
            url: '/pos/sales',
            icon: ReceiptText,
        });
    }

    const inventoryItems: NavItem[] = [];

    if (capabilities?.canManageCatalog) {
        inventoryItems.push(
            {
                title: t('nav_categories', 'Categories'),
                url: '/catalog/categories',
                icon: FolderTree,
            },
            {
                title: t('nav_units', 'Units'),
                url: '/catalog/units',
                icon: Ruler,
            },
            {
                title: t('nav_products', 'Products'),
                url: '/catalog/products',
                icon: Package,
            },
        );
    }

    if (capabilities?.canManageVendors) {
        inventoryItems.push({
            title: t('nav_vendors', 'Vendors'),
            url: '/vendors',
            icon: Truck,
        });
    }

    if (capabilities?.canManageStock) {
        inventoryItems.push(
            { title: t('stock_balances', 'Branch stock'), url: '/stock/branch-stock', icon: Warehouse },
            { title: t('goods_receipts', 'Goods receipts'), url: '/stock/goods-receipts', icon: ClipboardList },
            { title: t('stock_movements', 'Stock movements'), url: '/stock/movements', icon: Package },
        );
    }

    const adminItems: NavItem[] = [];

    if (capabilities?.canManageShopSettings) {
        adminItems.push({
            title: t('nav_shop_settings', 'Shop Settings'),
            url: '/admin/shop-settings',
            icon: SlidersHorizontal,
        });
    }

    if (capabilities?.canManageBranches) {
        adminItems.push({
            title: t('nav_branches', 'Branches'),
            url: '/admin/branches',
            icon: Building2,
        });
    }

    if (capabilities?.canManageStaff) {
        adminItems.push({
            title: t('nav_staff', 'Staff'),
            url: '/admin/staff',
            icon: Users,
        });
    }

    const groups: NavGroup[] = [
        {
            title: t('nav_pos', 'POS'),
            items: posItems,
        },
    ];

    if (inventoryItems.length > 0) {
        groups.push({
            title: t('nav_inventory', 'Inventory'),
            items: inventoryItems,
        });
    }

    if (adminItems.length > 0) {
        groups.push({
            title: t('nav_admin', 'Administration'),
            items: adminItems,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="border-sidebar-border/60 border-b py-2">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="h-10">
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="py-1">
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter className="border-sidebar-border/60 border-t py-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
