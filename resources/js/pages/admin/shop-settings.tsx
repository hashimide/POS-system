import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type TenantStatus } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Percent, Save, Store } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface ShopProps {
    shop: {
        name: string;
        status: TenantStatus;
        cashier_max_discount_bps: number;
        cashier_max_discount_percent: string;
    };
}

export default function ShopSettings({ shop }: ShopProps) {
    const { t } = useTranslations();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('shop_settings_title', 'Shop Settings'), href: '/admin/shop-settings' },
    ];

    const { data, setData, patch, processing, errors } = useForm({
        name: shop.name,
        cashier_max_discount_percent: shop.cashier_max_discount_percent,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('admin.shop-settings.update'), {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('shop_settings_title', 'Shop Settings')} />

            <div className="space-y-5">
                <PageHeader
                    title={t('shop_settings_title', 'Shop Settings')}
                    description={t('shop_settings_description')}
                    badge={
                        <StatusBadge
                            label={shop.status === 'active' ? t('status_active') : t('status_suspended')}
                            tone={shop.status === 'active' ? 'success' : 'destructive'}
                        />
                    }
                />

                <form onSubmit={submit} className="max-w-2xl">
                    <Card>
                        <CardHeader className="border-b">
                            <div className="flex items-center gap-2">
                                <Store className="text-primary size-4" />
                                <CardTitle>{t('shop_settings_title')}</CardTitle>
                            </div>
                            <CardDescription>{t('shop_settings_description')}</CardDescription>
                        </CardHeader>

                        <CardContent className="space-y-4 pt-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="shop_name" className="text-xs font-medium">
                                    {t('shop_name')}
                                </Label>
                                <Input
                                    id="shop_name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="cashier_max_discount_percent" className="text-xs font-medium">
                                    {t('cashier_max_discount_percent')}
                                </Label>
                                <div className="relative max-w-xs">
                                    <Input
                                        id="cashier_max_discount_percent"
                                        type="text"
                                        inputMode="decimal"
                                        value={data.cashier_max_discount_percent}
                                        onChange={(e) => setData('cashier_max_discount_percent', e.target.value)}
                                        className="pr-9 tabular-nums"
                                        placeholder="5.00"
                                        required
                                    />
                                    <Percent className="text-muted-foreground pointer-events-none absolute top-1/2 right-3 size-3.5 -translate-y-1/2" />
                                </div>
                                <p className="text-muted-foreground text-xs">{t('cashier_max_discount_hint')}</p>
                                <InputError message={errors.cashier_max_discount_percent} />
                            </div>

                            <div className="bg-muted/40 flex items-center justify-between gap-4 rounded-md border px-3 py-2.5">
                                <div className="min-w-0 space-y-0.5">
                                    <p className="text-xs font-medium">{t('shop_status')}</p>
                                    <p className="text-muted-foreground text-xs">{t('shop_status_managed_hint')}</p>
                                </div>
                                <StatusBadge
                                    label={shop.status === 'active' ? t('status_active') : t('status_suspended')}
                                    tone={shop.status === 'active' ? 'success' : 'destructive'}
                                />
                            </div>
                        </CardContent>

                        <CardFooter className="border-t pt-4">
                            <Button type="submit" disabled={processing}>
                                {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                                {processing ? t('saving') : t('save_shop_settings')}
                            </Button>
                        </CardFooter>
                    </Card>
                </form>
            </div>
        </AppLayout>
    );
}
