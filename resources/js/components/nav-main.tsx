import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavGroup } from '@/types';
import { Link, usePage } from '@inertiajs/react';

function isUrlActive(currentUrl: string, itemUrl: string): boolean {
    const currentPath = currentUrl.split('?')[0];

    if (itemUrl === '/dashboard') {
        return currentPath === '/dashboard';
    }

    return currentPath === itemUrl || currentPath.startsWith(`${itemUrl}/`);
}

export function NavMain({ groups = [] }: { groups: NavGroup[] }) {
    const page = usePage();

    return (
        <>
            {groups.map((group) => (
                <SidebarGroup key={group.title} className="px-2 py-1.5">
                    <SidebarGroupLabel className="text-muted-foreground/80 h-7 px-2 text-[11px] font-medium tracking-wide uppercase">
                        {group.title}
                    </SidebarGroupLabel>
                    <SidebarMenu className="gap-0.5">
                        {group.items.map((item) => {
                            const active = item.isActive ?? isUrlActive(page.url, item.url);

                            return (
                                <SidebarMenuItem key={item.url}>
                                    <SidebarMenuButton asChild isActive={active} tooltip={{ children: item.title }} className="h-8 text-[13px]">
                                        <Link href={item.url} prefetch>
                                            {item.icon && <item.icon className="size-4 shrink-0" />}
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
