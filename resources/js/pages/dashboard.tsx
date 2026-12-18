import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData, type UserRole } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Banknote,
    Building2,
    Clock,
    Package,
    Percent,
    Receipt,
    SlidersHorizontal,
    Truck,
    Users,
    type LucideIcon,
} from 'lucide-react';

interface DashboardMetrics {
    scope: UserRole;
    todaySalesPaisa: number;
    todaySalesFormatted: string;
    todayReceiptsCount: number;
    activeBranchesCount?: number;
    activeStaffCount?: number;
    openShiftsCount?: number;
    activeProductsCount?: number;
    activeVendorsCount?: number;
    openShift?: { id: number; opened_at: string | null } | null;
    discountCapPercent?: string;
}

interface StatCardProps {
    label: string;
    value: string | number;
    icon: LucideIcon;
    accent?: boolean;
    hint?: string;
}

function StatCard({ label, value, icon: Icon, accent = false, hint }: StatCardProps) {
    return (
        <Card className="transition-colors hover:border-primary/30">
            <CardContent className="p-4">
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 space-y-1">
                        <p className="text-muted-foreground text-xs font-medium">{label}</p>
                        <p className="text-foreground truncate text-2xl font-semibold tracking-tight tabular-nums">{value}</p>
                        {hint && <p className="text-muted-foreground text-[11px]">{hint}</p>}
                    </div>
                    <div
                        className={
                            accent
                                ? 'bg-primary/10 text-primary flex size-8 shrink-0 items-center justify-center rounded-md'
                                : 'bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-md'
                        }
                    >
                        <Icon className="size-4" />
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}

export default function Dashboard({ metrics }: { metrics: DashboardMetrics }) {
    const { auth, tenant, activeBranch, capabilities } = usePage<SharedData>().props;
    const { t } = useTranslations();

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('dashboard', 'Dashboard'),
            href: '/dashboard',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('dashboard', 'Dashboard')} />

            <div className="space-y-5">
                <PageHeader
                    title={t('dashboard', 'Dashboard')}
                    description={`${tenant?.name ?? t('app_name', 'POS System')} · ${activeBranch?.name ?? t('all_branches', 'All Branches')}`}
                    badge={
                        auth.user ? (
                            <StatusBadge
                                label={
                                    auth.user.role === 'shop_owner'
                                        ? t('role_shop_owner')
                                        : auth.user.role === 'manager'
                                          ? t('role_manager')
                                          : t('role_cashier')
                                }
                                tone={auth.user.role === 'shop_owner' ? 'success' : auth.user.role === 'manager' ? 'info' : 'neutral'}
                            />
                        ) : null
                    }
                />

                {metrics.scope === 'shop_owner' && (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <StatCard label={t('dashboard_today_sales')} value={metrics.todaySalesFormatted} icon={Banknote} accent />
                        <StatCard label={t('dashboard_today_receipts')} value={metrics.todayReceiptsCount} icon={Receipt} />
                        <StatCard label={t('dashboard_open_shifts')} value={metrics.openShiftsCount ?? 0} icon={Clock} />
                        <StatCard label={t('dashboard_active_branches')} value={metrics.activeBranchesCount ?? 0} icon={Building2} />
                        <StatCard label={t('dashboard_active_staff')} value={metrics.activeStaffCount ?? 0} icon={Users} />
                        <StatCard label={t('dashboard_active_products')} value={metrics.activeProductsCount ?? 0} icon={Package} />
                        <StatCard label={t('dashboard_active_vendors')} value={metrics.activeVendorsCount ?? 0} icon={Truck} />
                    </div>
                )}

                {metrics.scope === 'manager' && (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <StatCard label={t('dashboard_today_sales')} value={metrics.todaySalesFormatted} icon={Banknote} accent />
                        <StatCard label={t('dashboard_today_receipts')} value={metrics.todayReceiptsCount} icon={Receipt} />
                        <StatCard label={t('dashboard_open_shifts')} value={metrics.openShiftsCount ?? 0} icon={Clock} />
                        <StatCard label={t('dashboard_active_products')} value={metrics.activeProductsCount ?? 0} icon={Package} />
                        <StatCard label={t('dashboard_active_vendors')} value={metrics.activeVendorsCount ?? 0} icon={Truck} />
                    </div>
                )}

                {metrics.scope === 'cashier' && (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <StatCard
                            label={t('dashboard_my_shift')}
                            value={metrics.openShift ? t('dashboard_shift_open') : t('dashboard_shift_closed')}
                            icon={Clock}
                            accent={Boolean(metrics.openShift)}
                            hint={!metrics.openShift ? t('dashboard_no_shift_hint') : undefined}
                        />
                        <StatCard label={t('dashboard_my_today_sales')} value={metrics.todaySalesFormatted} icon={Banknote} accent />
                        <StatCard label={t('dashboard_today_receipts')} value={metrics.todayReceiptsCount} icon={Receipt} />
                        <StatCard label={t('dashboard_discount_cap')} value={`${metrics.discountCapPercent ?? '0.00'}%`} icon={Percent} />
                    </div>
                )}

                {capabilities && (capabilities.canManageShopSettings || capabilities.canManageBranches || capabilities.canManageStaff) && (
                    <div className="space-y-3">
                        <h2 className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{t('dashboard_quick_links')}</h2>
                        <div className="grid gap-3 md:grid-cols-3">
                            {capabilities.canManageShopSettings && (
                                <Link href="/admin/shop-settings" className="group block">
                                    <Card className="h-full transition-colors group-hover:border-primary/40 group-hover:bg-accent/30">
                                        <CardHeader className="flex-row items-center justify-between space-y-0 pb-2">
                                            <div className="flex items-center gap-2.5">
                                                <div className="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-md">
                                                    <SlidersHorizontal className="size-4" />
                                                </div>
                                                <CardTitle>{t('nav_shop_settings')}</CardTitle>
                                            </div>
                                            <ArrowRight className="text-muted-foreground size-4 transition-transform group-hover:translate-x-0.5" />
                                        </CardHeader>
                                        <CardContent>
                                            <CardDescription>{t('dashboard_manage_shop_desc')}</CardDescription>
                                        </CardContent>
                                    </Card>
                                </Link>
                            )}

                            {capabilities.canManageBranches && (
                                <Link href="/admin/branches" className="group block">
                                    <Card className="h-full transition-colors group-hover:border-primary/40 group-hover:bg-accent/30">
                                        <CardHeader className="flex-row items-center justify-between space-y-0 pb-2">
                                            <div className="flex items-center gap-2.5">
                                                <div className="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-md">
                                                    <Building2 className="size-4" />
                                                </div>
                                                <CardTitle>{t('nav_branches')}</CardTitle>
                                            </div>
                                            <ArrowRight className="text-muted-foreground size-4 transition-transform group-hover:translate-x-0.5" />
                                        </CardHeader>
                                        <CardContent>
                                            <CardDescription>{t('dashboard_manage_branches_desc')}</CardDescription>
                                        </CardContent>
                                    </Card>
                                </Link>
                            )}

                            {capabilities.canManageStaff && (
                                <Link href="/admin/staff" className="group block">
                                    <Card className="h-full transition-colors group-hover:border-primary/40 group-hover:bg-accent/30">
                                        <CardHeader className="flex-row items-center justify-between space-y-0 pb-2">
                                            <div className="flex items-center gap-2.5">
                                                <div className="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-md">
                                                    <Users className="size-4" />
                                                </div>
                                                <CardTitle>{t('nav_staff')}</CardTitle>
                                            </div>
                                            <ArrowRight className="text-muted-foreground size-4 transition-transform group-hover:translate-x-0.5" />
                                        </CardHeader>
                                        <CardContent>
                                            <CardDescription>{t('dashboard_manage_staff_desc')}</CardDescription>
                                        </CardContent>
                                    </Card>
                                </Link>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
