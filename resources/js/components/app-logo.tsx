import { useTranslations } from '@/hooks/use-translations';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';

export default function AppLogo() {
    const { tenant, activeBranch } = usePage<SharedData>().props;
    const { t } = useTranslations();

    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-7 shrink-0 items-center justify-center rounded-md shadow-2xs">
                <Store className="size-4" />
            </div>
            <div className="ml-1 grid flex-1 text-left leading-tight">
                <span className="truncate text-xs font-semibold tracking-tight">{tenant?.name ?? t('app_name', 'POS System')}</span>
                <span className="text-muted-foreground truncate text-[11px]">{activeBranch?.name ?? t('all_branches', 'All Branches')}</span>
            </div>
        </>
    );
}
