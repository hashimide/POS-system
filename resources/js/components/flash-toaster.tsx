import { useTranslations } from '@/hooks/use-translations';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, X } from 'lucide-react';
import { useEffect, useState } from 'react';

interface ToastState {
    id: number;
    type: 'success' | 'error';
    message: string;
}

export function FlashToaster() {
    const { flash } = usePage<SharedData>().props;
    const { t } = useTranslations();
    const [toast, setToast] = useState<ToastState | null>(null);

    useEffect(() => {
        if (flash?.success) {
            setToast({ id: Date.now(), type: 'success', message: flash.success });
            return;
        }

        if (flash?.error) {
            setToast({ id: Date.now(), type: 'error', message: flash.error });
        }
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        if (!toast) {
            return;
        }

        const timer = window.setTimeout(() => setToast(null), 4500);
        return () => window.clearTimeout(timer);
    }, [toast]);

    if (!toast) {
        return null;
    }

    const isSuccess = toast.type === 'success';

    return (
        <div
            role="status"
            aria-live="polite"
            className="pointer-events-none fixed right-4 bottom-4 z-50 flex max-w-sm items-center gap-3 rounded-lg border bg-card px-3.5 py-2.5 shadow-lg animate-in fade-in slide-in-from-bottom-2 print:hidden"
        >
            <span
                className={
                    isSuccess
                        ? 'bg-success-subtle text-success flex size-7 shrink-0 items-center justify-center rounded-md'
                        : 'bg-destructive-subtle text-destructive flex size-7 shrink-0 items-center justify-center rounded-md'
                }
            >
                {isSuccess ? <CheckCircle2 className="size-4" /> : <AlertCircle className="size-4" />}
            </span>
            <p className="text-foreground min-w-0 flex-1 text-xs font-medium">{toast.message}</p>
            <button
                type="button"
                onClick={() => setToast(null)}
                aria-label={t('close', 'Close')}
                className="text-muted-foreground hover:text-foreground pointer-events-auto rounded-sm p-1 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
            >
                <X className="size-3.5" />
            </button>
        </div>
    );
}
