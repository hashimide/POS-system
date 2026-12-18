import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { FlashToaster } from '@/components/flash-toaster';
import { type BreadcrumbItem } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
    fullWidth = false,
}: {
    children: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    fullWidth?: boolean;
}) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="bg-muted/30 min-w-0 overflow-x-clip print:m-0 print:rounded-none print:bg-white print:shadow-none">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div className="flex-1 p-4 md:p-5 print:p-0">
                    <div className={fullWidth ? 'w-full' : 'mx-auto w-full max-w-7xl'}>{children}</div>
                </div>
                <FlashToaster />
            </AppContent>
        </AppShell>
    );
}
