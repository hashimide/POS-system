import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Option = { id: number; name: string; code?: string };
type Pack = { id: number; name: string; base_quantity: string };
type Variant = { id: number; label: string; unit_code: string; packs: Pack[] };
type SavedLine = { variant_id: number; variant_pack_id: number; quantity: string; unit_cost: string };
type Receipt = { id: number; branch_id: number; vendor_id: number; vendor_invoice_no: string | null; received_on: string; items: SavedLine[] };
type Props = { receipt: Receipt | null; branches: Option[]; vendors: Option[]; variants: Variant[] };
type Line = { variant_id: string; variant_pack_id: string; quantity: string; unit_cost: string };
type FormData = { branch_id: string; vendor_id: string; vendor_invoice_no: string; received_on: string; items: Line[] };
const blankLine = (): Line => ({ variant_id: '', variant_pack_id: '', quantity: '1', unit_cost: '' });

export default function ReceiptForm({ receipt, branches, vendors, variants }: Props) {
    const { t } = useTranslations();
    const form = useForm<FormData>({
        branch_id: String(receipt?.branch_id ?? branches[0]?.id ?? ''),
        vendor_id: String(receipt?.vendor_id ?? ''),
        vendor_invoice_no: receipt?.vendor_invoice_no ?? '',
        received_on: receipt?.received_on ?? '',
        items: receipt?.items.map(item => ({ variant_id: String(item.variant_id), variant_pack_id: String(item.variant_pack_id), quantity: item.quantity, unit_cost: item.unit_cost })) ?? [blankLine()],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const updateLine = (index: number, next: Partial<Line>) => form.setData('items', form.data.items.map((line, i) => i === index ? { ...line, ...next } : line));
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (receipt) form.put(`/stock/goods-receipts/${receipt.id}`);
        else form.post('/stock/goods-receipts');
    };
    const title = receipt ? t('edit_receipt') : t('new_receipt');
    return <AppLayout breadcrumbs={[{ title: t('goods_receipts'), href: '/stock/goods-receipts' }, { title, href: receipt ? `/stock/goods-receipts/${receipt.id}/edit` : '/stock/goods-receipts/create' }]}>
        <Head title={title} /><form onSubmit={submit} className="space-y-4"><PageHeader title={title} description={t('receipts_description')} />
            <Card className="grid gap-4 p-4 sm:grid-cols-2">
                <div><Label htmlFor="branch">{t('branch')}</Label><select id="branch" className="border-input bg-background h-9 w-full rounded-md border px-2" value={form.data.branch_id} onChange={e => form.setData('branch_id', e.target.value)}><option value="">{t('branch')}</option>{branches.map(b => <option key={b.id} value={b.id}>{b.name}</option>)}</select><InputError message={form.errors.branch_id} /></div>
                <div><Label htmlFor="vendor">{t('vendor')}</Label><select id="vendor" className="border-input bg-background h-9 w-full rounded-md border px-2" value={form.data.vendor_id} onChange={e => form.setData('vendor_id', e.target.value)}><option value="">{t('vendor')}</option>{vendors.map(v => <option key={v.id} value={v.id}>{v.code} · {v.name}</option>)}</select><InputError message={form.errors.vendor_id} /></div>
                <div><Label htmlFor="invoice">{t('invoice_number')}</Label><Input id="invoice" value={form.data.vendor_invoice_no} onChange={e => form.setData('vendor_invoice_no', e.target.value)} /><InputError message={form.errors.vendor_invoice_no} /></div>
                <div><Label htmlFor="received">{t('received_on')}</Label><Input id="received" type="date" value={form.data.received_on} onChange={e => form.setData('received_on', e.target.value)} /><InputError message={form.errors.received_on} /></div>
            </Card>
            <div className="space-y-3">{form.data.items.map((line, index) => {
                const variant = variants.find(v => String(v.id) === line.variant_id);
                return <Card key={index} className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><Label htmlFor={`variant-${index}`}>{t('product_variant')}</Label><select id={`variant-${index}`} className="border-input bg-background h-9 w-full rounded-md border px-2" value={line.variant_id} onChange={e => updateLine(index, { variant_id: e.target.value, variant_pack_id: '' })}><option value="">{t('select_variant')}</option>{variants.map(v => <option key={v.id} value={v.id}>{v.label}</option>)}</select><InputError message={errors[`items.${index}.variant_id`]} /></div>
                    <div><Label htmlFor={`pack-${index}`}>{t('pack_size')}</Label><select id={`pack-${index}`} className="border-input bg-background h-9 w-full rounded-md border px-2" value={line.variant_pack_id} onChange={e => updateLine(index, { variant_pack_id: e.target.value })}><option value="">{t('pack_size')}</option>{variant?.packs.map(p => <option key={p.id} value={p.id}>{p.name} · {p.base_quantity} {variant.unit_code}</option>)}</select><InputError message={errors[`items.${index}.variant_pack_id`]} /></div>
                    <div><Label htmlFor={`quantity-${index}`}>{t('quantity')}</Label><Input id={`quantity-${index}`} value={line.quantity} onChange={e => updateLine(index, { quantity: e.target.value })} inputMode="decimal" /><InputError message={errors[`items.${index}.quantity`]} /></div>
                    <div><Label htmlFor={`cost-${index}`}>{t('unit_cost')}</Label><Input id={`cost-${index}`} value={line.unit_cost} onChange={e => updateLine(index, { unit_cost: e.target.value })} inputMode="decimal" /><InputError message={errors[`items.${index}.unit_cost`]} /></div>
                    <Button type="button" variant="outline" size="sm" className="sm:w-fit" disabled={form.data.items.length === 1} onClick={() => form.setData('items', form.data.items.filter((_, i) => i !== index))}>{t('remove_line')}</Button>
                </Card>;
            })}</div>
            <InputError message={form.errors.items} /><div className="flex flex-wrap gap-2"><Button type="button" variant="outline" onClick={() => form.setData('items', [...form.data.items, blankLine()])}>{t('add_line')}</Button><Button disabled={form.processing}>{t('save_draft')}</Button><Button type="button" variant="ghost" asChild><Link href={receipt ? `/stock/goods-receipts/${receipt.id}` : '/stock/goods-receipts'}>{t('cancel')}</Link></Button></div>
        </form>
    </AppLayout>;
}
