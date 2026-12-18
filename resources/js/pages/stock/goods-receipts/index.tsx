import { PageHeader } from '@/components/page-header';
import { PaginationBar } from '@/components/pagination-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type PaginatedData } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

type Option = { id: number; name: string };
type Receipt = { id: number; branch_name: string; vendor_name: string; received_on: string; vendor_invoice_no: string | null; status: string; grn_no: string | null; items_count: number; total_formatted: string };
type Props = { receipts: PaginatedData<Receipt>; branches: Option[]; filters: { branch_id: string; status: string } };

export default function ReceiptsIndex({ receipts, branches, filters }: Props) {
    const { t } = useTranslations();
    const filter = (next: Partial<Props['filters']>) => router.get('/stock/goods-receipts', { ...filters, ...next }, { preserveState: true, replace: true });
    return <AppLayout breadcrumbs={[{ title: t('goods_receipts'), href: '/stock/goods-receipts' }]}>
        <Head title={t('goods_receipts')} /><div className="space-y-4"><PageHeader title={t('goods_receipts')} description={t('receipts_description')} actions={<Button asChild><Link href="/stock/goods-receipts/create">{t('new_receipt')}</Link></Button>} />
            <Card className="overflow-hidden"><div className="flex flex-wrap gap-2 p-3"><select aria-label={t('branch')} className="border-input bg-background h-9 rounded-md border px-2" value={filters.branch_id} onChange={e => filter({ branch_id: e.target.value })}><option value="">{t('all_branches')}</option>{branches.map(b => <option key={b.id} value={b.id}>{b.name}</option>)}</select><select aria-label={t('status')} className="border-input bg-background h-9 rounded-md border px-2" value={filters.status} onChange={e => filter({ status: e.target.value })}><option value="">{t('all_statuses')}</option><option value="draft">{t('status_draft', 'Draft')}</option><option value="posted">{t('status_posted', 'Posted')}</option></select></div>
                <div className="overflow-x-auto"><Table><TableHeader><TableRow><TableHead>{t('received_on')}</TableHead><TableHead>GRN</TableHead><TableHead>{t('branch')}</TableHead><TableHead>{t('vendor')}</TableHead><TableHead>{t('invoice_number')}</TableHead><TableHead>{t('status')}</TableHead><TableHead className="text-right">{t('total')}</TableHead></TableRow></TableHeader><TableBody>{receipts.data.map(r => <TableRow key={r.id}><TableCell className="tabular-nums">{r.received_on}</TableCell><TableCell><Link className="text-primary underline-offset-4 hover:underline" href={`/stock/goods-receipts/${r.id}`}>{r.grn_no ?? `Draft #${r.id}`}</Link></TableCell><TableCell>{r.branch_name}</TableCell><TableCell>{r.vendor_name}</TableCell><TableCell>{r.vendor_invoice_no ?? '—'}</TableCell><TableCell>{r.status}</TableCell><TableCell className="text-right tabular-nums">{r.total_formatted}</TableCell></TableRow>)}</TableBody></Table></div>
                {receipts.data.length === 0 && <p className="text-muted-foreground p-6 text-center text-sm">{t('no_results')}</p>}<PaginationBar paginated={receipts} />
            </Card>
        </div>
    </AppLayout>;
}
