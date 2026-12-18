import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';

type Line = { id: number; product_code: string; product_name: string; variant_name: string; pack_name: string; quantity: string; base_quantity_per_pack: string; unit_code: string; unit_cost: string; line_total_formatted: string };
type Receipt = { id: number; branch_name: string; vendor_name: string; vendor_invoice_no: string | null; received_on: string; status: string; grn_no: string | null; posted_at: string | null; posted_by_name: string | null; total_formatted: string; items: Line[] };

export default function ReceiptShow({ receipt }: { receipt: Receipt }) {
    const { t } = useTranslations();
    const base = `/stock/goods-receipts/${receipt.id}`;
    const post = () => { if (window.confirm(t('confirm_post_receipt'))) router.post(`${base}/post`); };
    const remove = () => { if (window.confirm(t('confirm_delete_draft'))) router.delete(base); };
    return <AppLayout breadcrumbs={[{ title: t('goods_receipts'), href: '/stock/goods-receipts' }, { title: receipt.grn_no ?? `Draft #${receipt.id}`, href: base }]}>
        <Head title={receipt.grn_no ?? t('edit_receipt')} /><div className="space-y-4"><PageHeader title={receipt.grn_no ?? `Draft #${receipt.id}`} description={`${receipt.vendor_name} · ${receipt.branch_name} · ${receipt.received_on}`} actions={receipt.status === 'draft' ? <div className="flex flex-wrap gap-2"><Button variant="outline" asChild><Link href={`${base}/edit`}>{t('edit_receipt')}</Link></Button><Button variant="destructive" onClick={remove}>{t('delete_draft')}</Button><Button onClick={post}>{t('post_receipt')}</Button></div> : null} />
            <Card className="p-4 text-sm"><div className="grid gap-2 sm:grid-cols-2"><p><span className="text-muted-foreground">{t('status')}:</span> {receipt.status}</p><p><span className="text-muted-foreground">{t('invoice_number')}:</span> {receipt.vendor_invoice_no ?? '—'}</p>{receipt.posted_at && <p><span className="text-muted-foreground">{t('posted_by')}:</span> {receipt.posted_by_name} · {new Date(receipt.posted_at).toLocaleString()}</p>}</div></Card>
            <Card className="overflow-hidden"><div className="overflow-x-auto"><Table><TableHeader><TableRow><TableHead>{t('nav_products')}</TableHead><TableHead>{t('product_variant')}</TableHead><TableHead>{t('pack_size')}</TableHead><TableHead className="text-right">{t('quantity')}</TableHead><TableHead className="text-right">{t('unit_cost')}</TableHead><TableHead className="text-right">{t('total')}</TableHead></TableRow></TableHeader><TableBody>{receipt.items.map(line => <TableRow key={line.id}><TableCell>{line.product_code} · {line.product_name}</TableCell><TableCell>{line.variant_name}</TableCell><TableCell>{line.pack_name} ({line.base_quantity_per_pack} {line.unit_code})</TableCell><TableCell className="text-right tabular-nums">{line.quantity}</TableCell><TableCell className="text-right tabular-nums">Rs {line.unit_cost}</TableCell><TableCell className="text-right tabular-nums">{line.line_total_formatted}</TableCell></TableRow>)}</TableBody></Table></div><p className="border-t p-4 text-right font-semibold tabular-nums">{t('total')}: {receipt.total_formatted}</p></Card>
        </div>
    </AppLayout>;
}
