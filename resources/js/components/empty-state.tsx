import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import * as React from 'react';

interface EmptyStateProps {
    icon: LucideIcon;
    title: string;
    description: string;
    action?: React.ReactNode;
    className?: string;
}

export function EmptyState({ icon: Icon, title, description, action, className }: EmptyStateProps) {
    return (
        <div className={cn('flex flex-col items-center justify-center rounded-lg border border-dashed px-6 py-10 text-center', className)}>
            <div className="bg-muted text-muted-foreground mb-3 flex size-10 items-center justify-center rounded-lg border">
                <Icon className="size-5" />
            </div>
            <h3 className="text-foreground text-sm font-semibold">{title}</h3>
            <p className="text-muted-foreground mt-1 max-w-sm text-xs">{description}</p>
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
