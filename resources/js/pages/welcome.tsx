import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslations } from '@/hooks/use-translations';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, BarChart3, Boxes, ScanBarcode, Store } from 'lucide-react';

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;
    const { t } = useTranslations();

    return (
        <>
            <Head title={t('welcome', 'Welcome')} />
            <div className="bg-background text-foreground flex min-h-svh flex-col">
                <header className="bg-card/80 border-b backdrop-blur-xs">
                    <div className="mx-auto flex h-14 w-full max-w-5xl items-center justify-between px-4 sm:px-6">
                        <div className="flex items-center gap-2.5">
                            <div className="bg-primary text-primary-foreground flex size-8 items-center justify-center rounded-md shadow-2xs">
                                <Store className="size-4" />
                            </div>
                            <span className="text-sm font-semibold tracking-tight">{t('app_name', 'POS System')}</span>
                        </div>

                        <nav className="flex items-center gap-2">
                            {auth.user ? (
                                <Button asChild size="sm">
                                    <Link href={route('dashboard')}>
                                        {t('welcome_cta_dashboard', 'Open Dashboard')}
                                        <ArrowRight className="size-3.5" />
                                    </Link>
                                </Button>
                            ) : (
                                <Button asChild size="sm">
                                    <Link href={route('login')}>
                                        {t('welcome_cta_login', 'Staff Sign In')}
                                        <ArrowRight className="size-3.5" />
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    </div>
                </header>

                <main className="mx-auto flex w-full max-w-5xl flex-1 flex-col justify-center px-4 py-12 sm:px-6">
                    <div className="max-w-2xl space-y-4">
                        <span className="bg-accent text-accent-foreground border-primary/15 inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium">
                            {t('welcome_badge', 'Retail POS & Inventory')}
                        </span>
                        <h1 className="text-foreground text-3xl font-semibold tracking-tight sm:text-4xl">{t('app_name', 'POS System')}</h1>
                        <p className="text-muted-foreground text-sm leading-relaxed sm:text-base">{t('welcome_subtitle')}</p>
                        <div className="pt-2">
                            {auth.user ? (
                                <Button asChild>
                                    <Link href={route('dashboard')}>
                                        {t('welcome_cta_dashboard', 'Open Dashboard')}
                                        <ArrowRight className="size-4" />
                                    </Link>
                                </Button>
                            ) : (
                                <Button asChild>
                                    <Link href={route('login')}>
                                        {t('welcome_cta_login', 'Staff Sign In')}
                                        <ArrowRight className="size-4" />
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>

                    <div className="mt-10 grid gap-3 sm:grid-cols-3">
                        <Card>
                            <CardHeader className="pb-2">
                                <div className="bg-primary/10 text-primary mb-2 flex size-8 items-center justify-center rounded-md">
                                    <ScanBarcode className="size-4" />
                                </div>
                                <CardTitle>{t('welcome_feature_checkout_title')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <CardDescription>{t('welcome_feature_checkout_desc')}</CardDescription>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="pb-2">
                                <div className="bg-primary/10 text-primary mb-2 flex size-8 items-center justify-center rounded-md">
                                    <Boxes className="size-4" />
                                </div>
                                <CardTitle>{t('welcome_feature_inventory_title')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <CardDescription>{t('welcome_feature_inventory_desc')}</CardDescription>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="pb-2">
                                <div className="bg-primary/10 text-primary mb-2 flex size-8 items-center justify-center rounded-md">
                                    <BarChart3 className="size-4" />
                                </div>
                                <CardTitle>{t('welcome_feature_reports_title')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <CardDescription>{t('welcome_feature_reports_desc')}</CardDescription>
                            </CardContent>
                        </Card>
                    </div>
                </main>
            </div>
        </>
    );
}
