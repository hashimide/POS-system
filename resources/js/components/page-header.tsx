import { cn } from '@/lib/utils';
import * as React from 'react';

interface PageHeaderProps {
    title: string;
    description?: string;
    badge?: React.ReactNode;
    actions?: React.ReactNode;
    className?: string;
}

export function PageHeader({ title, description, badge, actions, className }: PageHeaderProps) {
    return (
        <div className={cn('flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between', className)}>
            <div className="min-w-0 space-y-0.5">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-foreground text-lg font-semibold tracking-tight">{title}</h1>
                    {badge}
                </div>
                {description && <p className="text-muted-foreground text-xs sm:text-sm">{description}</p>}
            </div>
            {actions && <div className="flex shrink-0 items-center gap-2">{actions}</div>}
        </div>
    );
}
