import { useTranslations } from '@/hooks/use-translations';
import { Link } from '@inertiajs/react';
import { Store } from 'lucide-react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    const { t } = useTranslations();

    return (
        <div className="bg-muted/35 flex min-h-svh flex-col items-center justify-center p-4 sm:p-6">
            <div className="w-full max-w-[380px]">
                <div className="bg-card rounded-xl border p-6 shadow-xs">
                    <div className="mb-6 flex flex-col items-center gap-3 text-center">
                        <Link
                            href={route('home')}
                            className="bg-primary text-primary-foreground flex size-10 items-center justify-center rounded-lg shadow-xs transition-opacity hover:opacity-90"
                        >
                            <Store className="size-5" />
                            <span className="sr-only">{t('app_name', 'POS System')}</span>
                        </Link>

                        <div className="space-y-1">
                            <h1 className="text-foreground text-lg font-semibold tracking-tight">{title}</h1>
                            {description && <p className="text-muted-foreground text-xs">{description}</p>}
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
