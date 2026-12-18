import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { StatusBadge } from '@/components/status-badge';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useTranslations } from '@/hooks/use-translations';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData, type UserRole } from '@/types';
import { usePage } from '@inertiajs/react';
import { Building2 } from 'lucide-react';

function roleLabelKey(role: UserRole): string {
    switch (role) {
        case 'shop_owner':
            return 'role_shop_owner';
        case 'manager':
            return 'role_manager';
        case 'cashier':
            return 'role_cashier';
    }
}

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth, activeBranch } = usePage<SharedData>().props;
    const { t } = useTranslations();

    return (
        <header className="bg-card/85 border-border/70 sticky top-0 z-20 flex h-12 shrink-0 items-center justify-between gap-3 border-b px-4 backdrop-blur-xs transition-[width,height] ease-linear print:hidden">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1 size-8" />
                <div className="bg-border hidden h-4 w-px sm:block" aria-hidden="true" />
                <div className="min-w-0 truncate">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>

            <div className="flex shrink-0 items-center gap-2">
                <div className="bg-muted/70 text-muted-foreground hidden items-center gap-1.5 rounded-md border px-2 py-1 text-xs md:inline-flex">
                    <Building2 className="size-3.5 shrink-0" />
                    <span className="max-w-[140px] truncate font-medium">{activeBranch?.name ?? t('all_branches', 'All Branches')}</span>
                </div>

                {auth.user && (
                    <StatusBadge
                        label={t(roleLabelKey(auth.user.role))}
                        tone={auth.user.role === 'shop_owner' ? 'success' : auth.user.role === 'manager' ? 'info' : 'neutral'}
                        showDot={false}
                        className="hidden sm:inline-flex"
                    />
                )}

                <AppearanceToggleDropdown />
            </div>
        </header>
    );
}
