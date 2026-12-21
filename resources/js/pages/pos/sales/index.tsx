import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { PaginationBar } from '@/components/pagination-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PaginatedData, type PosBranchOption, type SaleRow } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ReceiptText, Search, ShoppingCart } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface SalesIndexProps {
    sales: PaginatedData<SaleRow>;
    branches: PosBranchOption[];
    filters: {
        branch_id: string;
        search: string;
        shift_id: string;
        date: string;
    };
}

export default function SalesIndex({ sales, branches, filters }: SalesIndexProps) {
    const { t } = useTranslations();
    const [search, setSearch] = useState(filters.search);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('sales_title', 'Sales & Receipts'), href: '/pos/sales' },
    ];

    const applyFilter = (next: Partial<SalesIndexProps['filters']>) => {
        router.get('/pos/sales', { ...filters, ...next }, { preserveState: true, replace: true });
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        applyFilter({ search });
    };

    const hasFilters = filters.branch_id !== '' || filters.search !== '' || filters.shift_id !== '' || filters.date !== '';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('sales_title', 'Sales & Receipts')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('sales_title', 'Sales & Receipts')}
                    description={t('sales_description', 'Browse completed cash sales and reprint 80 mm customer receipts.')}
                    actions={
                        <Button size="sm" asChild>
                            <Link href="/pos/checkout">
                                <ShoppingCart className="mr-1.5 size-4" />
                                {t('new_sale', 'New sale')}
                            </Link>
                        </Button>
                    }
                />

                <Card className="overflow-hidden">
                    <div className="flex flex-wrap items-center gap-2 border-b p-3">
                        {branches.length > 1 && (
                            <Select value={filters.branch_id || 'all'} onValueChange={(value) => applyFilter({ branch_id: value === 'all' ? '' : value })}>
                                <SelectTrigger className="h-9 w-[190px]" aria-label={t('branch', 'Branch')}>
                                    <SelectValue placeholder={t('all_branches', 'All branches')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('all_branches', 'All branches')}</SelectItem>
                                    {branches.map((branch) => (
                                        <SelectItem key={branch.id} value={String(branch.id)}>
                                            {branch.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}

                        <form onSubmit={submitSearch} className="relative flex flex-1 items-center gap-2 sm:max-w-xs">
                            <div className="relative flex-1">
                                <Search className="text-muted-foreground pointer-events-none absolute top-2.5 left-3 size-4" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder={t('sales_search_placeholder', 'Search by receipt number (e.g. RCP-000001)...')}
                                    aria-label={t('receipt_no', 'Receipt #')}
                                    className="h-9 pl-9 font-mono text-sm"
                                />
                            </div>
                            <Button type="submit" variant="secondary" size="sm" className="h-9">
                                {t('search', 'Search')}
                            </Button>
                        </form>

                        <Input
                            type="date"
                            value={filters.date}
                            onChange={(e) => applyFilter({ date: e.target.value })}
                            aria-label={t('sold_at', 'Date & time')}
                            className="h-9 w-[165px] tabular-nums"
                        />

                        {hasFilters && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setSearch('');
                                    applyFilter({ branch_id: '', search: '', shift_id: '', date: '' });
                                }}
                            >
                                {t('reset_filters', 'Reset filters')}
                            </Button>
                        )}
                    </div>

                    {sales.data.length === 0 ? (
                        <div className="p-6">
                            <EmptyState
                                icon={ReceiptText}
                                title={t('sales_empty_title', 'No sales found')}
                                description={t('sales_empty_desc', 'Completed sales will appear here once cashiers check out.')}
                                action={
                                    hasFilters ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                setSearch('');
                                                applyFilter({ branch_id: '', search: '', shift_id: '', date: '' });
                                            }}
                                        >
                                            {t('reset_filters', 'Reset filters')}
                                        </Button>
                                    ) : undefined
                                }
                            />
                        </div>
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('receipt_no', 'Receipt #')}</TableHead>
                                            <TableHead>{t('branch', 'Branch')}</TableHead>
                                            <TableHead>{t('cashier', 'Cashier')}</TableHead>
                                            <TableHead>{t('sold_at', 'Date & time')}</TableHead>
                                            <TableHead className="text-right">{t('items_count', 'Items')}</TableHead>
                                            <TableHead className="text-right">{t('discount', 'Discount')}</TableHead>
                                            <TableHead className="text-right">{t('total', 'Total')}</TableHead>
                                            <TableHead className="text-right">{t('tendered', 'Tendered')}</TableHead>
                                            <TableHead className="text-right">{t('change', 'Change')}</TableHead>
                                            <TableHead className="text-right">{t('actions', 'Actions')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {sales.data.map((sale) => (
                                            <TableRow key={sale.id}>
                                                <TableCell className="font-mono font-medium tabular-nums">
                                                    <Link href={`/pos/sales/${sale.id}`} className="text-primary hover:underline">
                                                        {sale.receipt_no}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>{sale.branch_name}</TableCell>
                                                <TableCell>{sale.cashier_name}</TableCell>
                                                <TableCell className="text-muted-foreground tabular-nums">{sale.created_at_display}</TableCell>
                                                <TableCell className="text-right tabular-nums">{sale.items_count}</TableCell>
                                                <TableCell className="text-right tabular-nums">{sale.discount_formatted}</TableCell>
                                                <TableCell className="text-right font-semibold tabular-nums">{sale.total_formatted}</TableCell>
                                                <TableCell className="text-right tabular-nums">{sale.tendered_formatted ?? '—'}</TableCell>
                                                <TableCell className="text-right tabular-nums">{sale.change_formatted ?? '—'}</TableCell>
                                                <TableCell className="text-right">
                                                    <Button variant="outline" size="sm" asChild className="h-8">
                                                        <Link href={`/pos/sales/${sale.id}`}>{t('view_receipt', 'Receipt')}</Link>
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                            <PaginationBar paginated={sales} />
                        </>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
