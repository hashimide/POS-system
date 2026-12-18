import { PageHeader } from '@/components/page-header';
import { PaginationBar } from '@/components/pagination-bar';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type PaginatedData } from '@/types';
import { Head, router } from '@inertiajs/react';

type Option = { id: number; name: string };
type Movement = { id: number; created_at: string; branch_name: string; product_name: string; product_code: string; variant_name: string; unit_code: string; type: string; quantity: string; note: string | null; actor_name: string; reference_id: number | null };
type Props = { movements: PaginatedData<Movement>; branches: Option[]; filters: { branch_id: string; type: string } };

export default function MovementsPage({ movements, branches, filters }: Props) {
    const { t } = useTranslations();
    const filter = (next: Partial<Props['filters']>) => router.get('/stock/movements', { ...filters, ...next }, { preserveState: true, replace: true });
    return <AppLayout breadcrumbs={[{ title: t('stock_movements'), href: '/stock/movements' }]}>
        <Head title={t('stock_movements')} /><div className="space-y-4"><PageHeader title={t('stock_movements')} description={t('movements_description')} />
            <Card className="overflow-hidden"><div className="flex flex-wrap gap-2 p-3"><select aria-label={t('branch')} className="border-input bg-background h-9 rounded-md border px-2" value={filters.branch_id} onChange={e => filter({ branch_id: e.target.value })}><option value="">{t('all_branches')}</option>{branches.map(b => <option key={b.id} value={b.id}>{b.name}</option>)}</select><select aria-label={t('movement_type')} className="border-input bg-background h-9 rounded-md border px-2" value={filters.type} onChange={e => filter({ type: e.target.value })}><option value="">{t('all_types')}</option><option value="grn">GRN</option><option value="adjustment">{t('adjust_stock')}</option><option value="sale">{t('sale')}</option></select></div>
                <div className="overflow-x-auto"><Table><TableHeader><TableRow><TableHead>{t('date')}</TableHead><TableHead>{t('branch')}</TableHead><TableHead>{t('nav_products')}</TableHead><TableHead>{t('movement_type')}</TableHead><TableHead className="text-right">{t('quantity')}</TableHead><TableHead>{t('recorded_by')}</TableHead><TableHead>{t('adjustment_note')}</TableHead></TableRow></TableHeader><TableBody>{movements.data.map(m => <TableRow key={m.id}><TableCell className="whitespace-nowrap tabular-nums">{new Date(m.created_at).toLocaleString()}</TableCell><TableCell>{m.branch_name}</TableCell><TableCell>{m.product_code} · {m.product_name} / {m.variant_name}</TableCell><TableCell>{m.type}{m.reference_id && <span className="text-muted-foreground ml-1">#{m.reference_id}</span>}</TableCell><TableCell className="text-right tabular-nums">{m.quantity} {m.unit_code}</TableCell><TableCell>{m.actor_name ?? '—'}</TableCell><TableCell>{m.note ?? '—'}</TableCell></TableRow>)}</TableBody></Table></div>
                {movements.data.length === 0 && <p className="text-muted-foreground p-6 text-center text-sm">{t('no_results')}</p>}<PaginationBar paginated={movements} />
            </Card>
        </div>
    </AppLayout>;
}
