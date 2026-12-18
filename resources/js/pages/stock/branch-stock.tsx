import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { PaginationBar } from '@/components/pagination-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type PaginatedData } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

type Option = { id: number; name?: string; label?: string };
type Stock = { id: number; branch_id: number; branch_name: string; variant_id: number; product_name: string; product_code: string; variant_name: string; unit_code: string; quantity: string; average_cost_formatted: string; low_stock: boolean };
type Props = { stocks: PaginatedData<Stock>; branches: Option[]; variants: Option[]; filters: { branch_id: string; search: string } };

export default function BranchStockPage({ stocks, branches, variants, filters }: Props) {
    const { t } = useTranslations();
    const [search, setSearch] = useState(filters.search);
    const form = useForm({ branch_id: filters.branch_id || String(branches[0]?.id ?? ''), variant_id: '', quantity: '', note: '' });
    const [adjustOpen, setAdjustOpen] = useState(false);
    const filter = (next: Partial<Props['filters']>) => router.get('/stock/branch-stock', { ...filters, ...next }, { preserveState: true, replace: true });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/stock/adjustments', { onSuccess: () => setAdjustOpen(false) });
    };

    return <AppLayout breadcrumbs={[{ title: t('stock_balances'), href: '/stock/branch-stock' }]}>
        <Head title={t('stock_balances')} />
        <div className="space-y-4">
            <PageHeader title={t('stock_balances')} description={t('stock_description')} actions={<Button onClick={() => setAdjustOpen(!adjustOpen)}>{t('adjust_stock')}</Button>} />
            {adjustOpen && <Card className="p-4"><form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                <div><Label htmlFor="adjust-branch">{t('branch')}</Label><select id="adjust-branch" className="border-input bg-background h-9 w-full rounded-md border px-2" value={form.data.branch_id} onChange={e => form.setData('branch_id', e.target.value)}>{branches.filter(b => (b as Option & { is_active?: boolean }).is_active !== false).map(b => <option key={b.id} value={b.id}>{b.name}</option>)}</select><InputError message={form.errors.branch_id} /></div>
                <div><Label htmlFor="adjust-variant">{t('product_variant')}</Label><select id="adjust-variant" className="border-input bg-background h-9 w-full rounded-md border px-2" value={form.data.variant_id} onChange={e => form.setData('variant_id', e.target.value)}><option value="">{t('select_variant')}</option>{variants.map(v => <option key={v.id} value={v.id}>{v.label}</option>)}</select><InputError message={form.errors.variant_id} /></div>
                <div><Label htmlFor="adjust-quantity">{t('signed_quantity')}</Label><Input id="adjust-quantity" value={form.data.quantity} onChange={e => form.setData('quantity', e.target.value)} inputMode="decimal" placeholder="-2 or 3.5" /><InputError message={form.errors.quantity} /></div>
                <div><Label htmlFor="adjust-note">{t('adjustment_note')}</Label><Textarea id="adjust-note" value={form.data.note} onChange={e => form.setData('note', e.target.value)} /><InputError message={form.errors.note} /></div>
                <Button disabled={form.processing} className="sm:col-span-2 sm:w-fit">{t('adjust_stock')}</Button>
            </form></Card>}
            <Card className="overflow-hidden"><div className="flex flex-wrap gap-2 p-3"><select aria-label={t('branch')} className="border-input bg-background h-9 rounded-md border px-2" value={filters.branch_id} onChange={e => filter({ branch_id: e.target.value })}><option value="">{t('all_branches')}</option>{branches.map(b => <option key={b.id} value={b.id}>{b.name}</option>)}</select><form onSubmit={e => { e.preventDefault(); filter({ search }); }}><Input value={search} onChange={e => setSearch(e.target.value)} placeholder={t('search')} aria-label={t('search')} /></form></div>
                <div className="overflow-x-auto"><Table><TableHeader><TableRow><TableHead>{t('branch')}</TableHead><TableHead>{t('nav_products')}</TableHead><TableHead>{t('product_variant')}</TableHead><TableHead className="text-right">{t('quantity')}</TableHead><TableHead className="text-right">{t('average_cost')}</TableHead></TableRow></TableHeader><TableBody>{stocks.data.map(s => <TableRow key={s.id}><TableCell>{s.branch_name}</TableCell><TableCell>{s.product_code} · {s.product_name}</TableCell><TableCell>{s.variant_name}</TableCell><TableCell className="text-right tabular-nums">{s.quantity} {s.unit_code}{s.low_stock && <span className="text-warning ml-2">{t('low_stock')}</span>}</TableCell><TableCell className="text-right tabular-nums">{s.average_cost_formatted}</TableCell></TableRow>)}</TableBody></Table></div>
                {stocks.data.length === 0 && <p className="text-muted-foreground p-6 text-center text-sm">{t('no_results')}</p>}<PaginationBar paginated={stocks} />
            </Card>
        </div>
    </AppLayout>;
}
