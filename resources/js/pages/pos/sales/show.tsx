import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type ReceiptDetail, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Printer, ShoppingCart } from 'lucide-react';
import { useEffect } from 'react';

interface SaleShowProps {
    receipt: ReceiptDetail;
    autoPrint: boolean;
}

export default function SaleShow({ receipt, autoPrint }: SaleShowProps) {
    const { t } = useTranslations();
    const { tenant } = usePage<SharedData>().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('sales_title', 'Sales & Receipts'), href: '/pos/sales' },
        { title: receipt.receipt_no, href: `/pos/sales/${receipt.id}` },
    ];

    useEffect(() => {
        if (!autoPrint) {
            return;
        }

        const timer = window.setTimeout(() => window.print(), 150);

        return () => window.clearTimeout(timer);
    }, [autoPrint, receipt.id]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('receipt_title', 'Receipt')} ${receipt.receipt_no}`} />

            <div className="space-y-4">
                <PageHeader
                    className="no-print"
                    title={`${t('receipt_title', 'Receipt')} ${receipt.receipt_no}`}
                    description={`${receipt.branch.name} · ${receipt.created_at_display}`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/pos/sales">
                                    <ArrowLeft className="mr-1.5 size-4" />
                                    {t('back_to_sales', 'Back to sales')}
                                </Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/pos/checkout">
                                    <ShoppingCart className="mr-1.5 size-4" />
                                    {t('new_sale', 'New sale')}
                                </Link>
                            </Button>
                            <Button size="sm" onClick={() => window.print()}>
                                <Printer className="mr-1.5 size-4" />
                                {t('reprint_receipt', 'Print / Reprint 80mm')}
                            </Button>
                        </div>
                    }
                />

                <div className="flex justify-center">
                    <Card className="receipt-80mm bg-card text-foreground mx-auto rounded-lg border p-4 font-mono text-xs shadow-xs">
                        {/* Header */}
                        <div className="space-y-1 text-center">
                            <p className="text-sm font-bold tracking-tight uppercase">{tenant?.name ?? receipt.branch.name}</p>
                            <p className="font-semibold">{receipt.branch.name}</p>
                            {receipt.branch.address && <p className="text-[11px] whitespace-pre-line">{receipt.branch.address}</p>}
                            {receipt.branch.receipt_header && (
                                <p className="pt-1 text-[11px] whitespace-pre-line">{receipt.branch.receipt_header}</p>
                            )}
                        </div>

                        <div className="border-border my-2.5 border-t border-dashed print:border-black" />

                        {/* Metadata */}
                        <div className="space-y-0.5 text-[11px]">
                            <div className="flex justify-between gap-2">
                                <span>{t('receipt_no', 'Receipt #')}</span>
                                <span className="font-semibold tabular-nums">{receipt.receipt_no}</span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span>{t('sold_at', 'Date & time')}</span>
                                <span className="tabular-nums">{receipt.created_at_display}</span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span>{t('cashier', 'Cashier')}</span>
                                <span>{receipt.cashier_name}</span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span>{t('nav_shifts', 'Shifts')}</span>
                                <span className="tabular-nums">#{receipt.shift_id}</span>
                            </div>
                        </div>

                        <div className="border-border my-2.5 border-t border-dashed print:border-black" />

                        {/* Line items */}
                        <div className="space-y-2">
                            {receipt.items.map((item) => (
                                <div key={item.id} className="space-y-0.5">
                                    <div className="flex justify-between gap-2 font-medium">
                                        <span className="min-w-0 flex-1 break-words">
                                            {item.product_name} ({item.variant_name} · {item.pack_name})
                                        </span>
                                        <span className="shrink-0 tabular-nums">{item.line_total_formatted}</span>
                                    </div>
                                    <div className="text-muted-foreground flex justify-between text-[11px] print:text-black">
                                        <span className="tabular-nums">
                                            {item.quantity_display} × {item.unit_price_formatted}
                                        </span>
                                        {item.discount_paisa > 0 && (
                                            <span className="tabular-nums">
                                                {t('discount', 'Discount')}: -{item.discount_formatted}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="border-border my-2.5 border-t border-dashed print:border-black" />

                        {/* Totals */}
                        <div className="space-y-1 text-[11px]">
                            <div className="flex justify-between gap-2">
                                <span>{t('subtotal', 'Subtotal')}</span>
                                <span className="tabular-nums">{receipt.subtotal_formatted}</span>
                            </div>
                            {receipt.discount_paisa > 0 && (
                                <div className="flex justify-between gap-2">
                                    <span>{t('discount', 'Discount')}</span>
                                    <span className="tabular-nums">-{receipt.discount_formatted}</span>
                                </div>
                            )}
                            <div className="flex justify-between gap-2 pt-1 text-sm font-bold">
                                <span>{t('total', 'Total')}</span>
                                <span className="tabular-nums">{receipt.total_formatted}</span>
                            </div>

                            {receipt.payment && (
                                <>
                                    <div className="border-border my-1.5 border-t border-dashed print:border-black" />
                                    <div className="flex justify-between gap-2">
                                        <span>{t('receipt_cash_payment', 'Cash Payment')}</span>
                                        <span className="tabular-nums">{receipt.payment.tendered_formatted}</span>
                                    </div>
                                    <div className="flex justify-between gap-2 font-semibold">
                                        <span>{t('change', 'Change')}</span>
                                        <span className="tabular-nums">{receipt.payment.change_formatted}</span>
                                    </div>
                                </>
                            )}
                        </div>

                        <div className="border-border my-2.5 border-t border-dashed print:border-black" />

                        {/* Footer */}
                        <div className="space-y-1 text-center text-[11px]">
                            {receipt.branch.receipt_footer && (
                                <p className="whitespace-pre-line">{receipt.branch.receipt_footer}</p>
                            )}
                            <p className="font-medium">{t('receipt_thank_you', 'Thank you for shopping with us!')}</p>
                        </div>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
