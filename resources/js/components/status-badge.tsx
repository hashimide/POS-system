import { cn } from '@/lib/utils';

type StatusTone = 'success' | 'warning' | 'destructive' | 'info' | 'neutral';

const toneClasses: Record<StatusTone, { wrapper: string; dot: string }> = {
    success: {
        wrapper: 'bg-success-subtle text-success border-success/20',
        dot: 'bg-success',
    },
    warning: {
        wrapper: 'bg-warning-subtle text-warning border-warning/25',
        dot: 'bg-warning',
    },
    destructive: {
        wrapper: 'bg-destructive-subtle text-destructive border-destructive/20',
        dot: 'bg-destructive',
    },
    info: {
        wrapper: 'bg-info-subtle text-info border-info/20',
        dot: 'bg-info',
    },
    neutral: {
        wrapper: 'bg-muted text-muted-foreground border-border',
        dot: 'bg-muted-foreground/60',
    },
};

interface StatusBadgeProps {
    label: string;
    tone?: StatusTone;
    showDot?: boolean;
    className?: string;
}

export function StatusBadge({ label, tone = 'neutral', showDot = true, className }: StatusBadgeProps) {
    const styles = toneClasses[tone];

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                styles.wrapper,
                className,
            )}
        >
            {showDot && <span className={cn('size-1.5 shrink-0 rounded-full', styles.dot)} aria-hidden="true" />}
            <span>{label}</span>
        </span>
    );
}
