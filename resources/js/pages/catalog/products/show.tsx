import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import {
    type BreadcrumbItem,
    type CategoryOption,
    type ProductDetail,
    type ProductVariantRow,
    type VariantPackRow,
} from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Barcode, Boxes, Info, Layers, LoaderCircle, Pencil, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface UnitOption {
    id: number;
    code: string;
    name: string;
    allows_decimal: boolean;
}

interface ProductShowPageProps {
    product: ProductDetail;
    variants: ProductVariantRow[];
    categories: CategoryOption[];
    units: UnitOption[];
    canManage: boolean;
}

type ProductEditFormData = {
    category_id: string;
    code: string;
    name: string;
    name_ur: string;
    track_stock: boolean;
    is_active: boolean;
    redirect_to: 'show';
};

type VariantFormData = {
    unit_id: string;
    name: string;
    reorder_level: string;
    is_active: boolean;
};

type PackFormData = {
    name: string;
    base_quantity: string;
    price_pkr: string;
    barcode: string;
    is_active: boolean;
};

export default function ProductShow({ product, variants, categories, units, canManage }: ProductShowPageProps) {
    const { t } = useTranslations();

    const [productSheetOpen, setProductSheetOpen] = useState(false);
    const [variantSheetOpen, setVariantSheetOpen] = useState(false);
    const [editingVariant, setEditingVariant] = useState<ProductVariantRow | null>(null);
    const [packSheetOpen, setPackSheetOpen] = useState(false);
    const [packVariant, setPackVariant] = useState<ProductVariantRow | null>(null);
    const [editingPack, setEditingPack] = useState<VariantPackRow | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('products_title', 'Products'), href: '/catalog/products' },
        { title: product.name, href: `/catalog/products/${product.id}` },
    ];

    const productForm = useForm<ProductEditFormData>({
        category_id: String(product.category_id),
        code: product.code,
        name: product.name,
        name_ur: product.name_ur ?? '',
        track_stock: product.track_stock,
        is_active: product.is_active,
        redirect_to: 'show',
    });

    const variantForm = useForm<VariantFormData>({
        unit_id: units[0] ? String(units[0].id) : '',
        name: 'Default',
        reorder_level: '0',
        is_active: true,
    });

    const packForm = useForm<PackFormData>({
        name: '',
        base_quantity: '1',
        price_pkr: '',
        barcode: '',
        is_active: true,
    });

    const openEditProductSheet = () => {
        productForm.clearErrors();
        productForm.setData({
            category_id: String(product.category_id),
            code: product.code,
            name: product.name,
            name_ur: product.name_ur ?? '',
            track_stock: product.track_stock,
            is_active: product.is_active,
            redirect_to: 'show',
        });
        setProductSheetOpen(true);
    };

    const submitProduct: FormEventHandler = (e) => {
        e.preventDefault();
        productForm.patch(route('catalog.products.update', product.id), {
            preserveScroll: true,
            onSuccess: () => setProductSheetOpen(false),
        });
    };

    const openCreateVariantSheet = () => {
        setEditingVariant(null);
        variantForm.clearErrors();
        variantForm.setData({
            unit_id: units[0] ? String(units[0].id) : '',
            name: variants.length === 0 ? 'Default' : '',
            reorder_level: '0',
            is_active: true,
        });
        setVariantSheetOpen(true);
    };

    const openEditVariantSheet = (variant: ProductVariantRow) => {
        setEditingVariant(variant);
        variantForm.clearErrors();
        variantForm.setData({
            unit_id: String(variant.unit_id),
            name: variant.name,
            reorder_level: variant.reorder_level_display,
            is_active: variant.is_active,
        });
        setVariantSheetOpen(true);
    };

    const submitVariant: FormEventHandler = (e) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setVariantSheetOpen(false),
        };

        if (editingVariant) {
            variantForm.patch(route('catalog.products.variants.update', [product.id, editingVariant.id]), options);
            return;
        }

        variantForm.post(route('catalog.products.variants.store', product.id), options);
    };

    const openCreatePackSheet = (variant: ProductVariantRow) => {
        setPackVariant(variant);
        setEditingPack(null);
        packForm.clearErrors();
        packForm.setData({
            name: '',
            base_quantity: '1',
            price_pkr: '',
            barcode: '',
            is_active: true,
        });
        setPackSheetOpen(true);
    };

    const openEditPackSheet = (variant: ProductVariantRow, pack: VariantPackRow) => {
        setPackVariant(variant);
        setEditingPack(pack);
        packForm.clearErrors();
        packForm.setData({
            name: pack.name,
            base_quantity: pack.base_quantity_display,
            price_pkr: pack.price_decimal,
            barcode: pack.barcode ?? '',
            is_active: pack.is_active,
        });
        setPackSheetOpen(true);
    };

    const submitPack: FormEventHandler = (e) => {
        e.preventDefault();
        if (!packVariant) {
            return;
        }

        const options = {
            preserveScroll: true,
            onSuccess: () => setPackSheetOpen(false),
        };

        if (editingPack) {
            packForm.patch(route('catalog.products.variants.packs.update', [product.id, packVariant.id, editingPack.id]), options);
            return;
        }

        packForm.post(route('catalog.products.variants.packs.store', [product.id, packVariant.id]), options);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${product.name} · ${t('products_title')}`} />

            <div className="space-y-4">
                <div>
                    <Link
                        href={route('catalog.products.index')}
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-medium transition-colors"
                    >
                        <ArrowLeft className="size-3.5" />
                        {t('back_to_products')}
                    </Link>
                </div>

                <PageHeader
                    title={product.name}
                    description={`${product.category_name}${product.name_ur ? ` · ${product.name_ur}` : ''}`}
                    badge={
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span className="bg-muted text-foreground rounded border px-1.5 py-0.5 font-mono text-xs font-semibold tabular-nums">
                                {product.code}
                            </span>
                            <StatusBadge
                                label={product.is_active ? t('status_active') : t('status_inactive')}
                                tone={product.is_active ? 'success' : 'neutral'}
                            />
                            <StatusBadge
                                label={product.track_stock ? t('product_tracked') : t('product_untracked')}
                                tone={product.track_stock ? 'info' : 'warning'}
                                showDot={false}
                            />
                        </div>
                    }
                    actions={
                        canManage ? (
                            <div className="flex items-center gap-2">
                                <Button variant="outline" onClick={openEditProductSheet}>
                                    <Pencil className="size-3.5" />
                                    {t('edit_product')}
                                </Button>
                                <Button onClick={openCreateVariantSheet}>
                                    <Plus className="size-4" />
                                    {t('add_variant')}
                                </Button>
                            </div>
                        ) : null
                    }
                />

                {!canManage && (
                    <div className="bg-info-subtle text-info border-info/20 flex items-center gap-2 rounded-lg border px-3 py-2 text-xs">
                        <Info className="size-4 shrink-0" />
                        <span>{t('catalog_read_only_hint')}</span>
                    </div>
                )}

                {variants.length === 0 ? (
                    <EmptyState
                        icon={Layers}
                        title={t('variants_empty_title')}
                        description={t('variants_empty_desc')}
                        action={
                            canManage ? (
                                <Button size="sm" onClick={openCreateVariantSheet}>
                                    <Plus className="size-3.5" />
                                    {t('add_variant')}
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <div className="space-y-4">
                        {variants.map((variant) => (
                            <Card key={variant.id} className="overflow-hidden">
                                <CardHeader className="bg-muted/25 flex flex-col gap-2 border-b sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <CardTitle>{variant.name}</CardTitle>
                                            <StatusBadge
                                                label={variant.is_active ? t('status_active') : t('status_inactive')}
                                                tone={variant.is_active ? 'success' : 'neutral'}
                                            />
                                            <StatusBadge
                                                label={`${variant.unit_code} · ${variant.unit_allows_decimal ? t('unit_mode_decimal') : t('unit_mode_whole')}`}
                                                tone={variant.unit_allows_decimal ? 'info' : 'neutral'}
                                                showDot={false}
                                            />
                                        </div>
                                        <p className="text-muted-foreground text-xs tabular-nums">
                                            {t('variant_reorder_level')}:{' '}
                                            <span className="text-foreground font-medium">
                                                {variant.reorder_level_display} {variant.unit_code}
                                            </span>
                                        </p>
                                    </div>

                                    {canManage && (
                                        <div className="flex shrink-0 items-center gap-1.5">
                                            <Button variant="outline" size="sm" onClick={() => openEditVariantSheet(variant)}>
                                                <Pencil className="size-3.5" />
                                                {t('edit_variant')}
                                            </Button>
                                            <Button size="sm" onClick={() => openCreatePackSheet(variant)}>
                                                <Plus className="size-3.5" />
                                                {t('add_pack')}
                                            </Button>
                                        </div>
                                    )}
                                </CardHeader>

                                <CardContent className="p-0">
                                    {variant.packs.length === 0 ? (
                                        <div className="p-4">
                                            <EmptyState
                                                icon={Boxes}
                                                title={t('packs_empty_title')}
                                                description={t('packs_empty_desc')}
                                                className="py-6"
                                                action={
                                                    canManage ? (
                                                        <Button size="sm" onClick={() => openCreatePackSheet(variant)}>
                                                            <Plus className="size-3.5" />
                                                            {t('add_pack')}
                                                        </Button>
                                                    ) : undefined
                                                }
                                            />
                                        </div>
                                    ) : (
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="hover:bg-transparent">
                                                    <TableHead>{t('pack_name')}</TableHead>
                                                    <TableHead className="text-right">{t('pack_base_quantity')}</TableHead>
                                                    <TableHead className="text-right">{t('pack_price_pkr')}</TableHead>
                                                    <TableHead>{t('pack_barcode')}</TableHead>
                                                    <TableHead>{t('branch_status')}</TableHead>
                                                    {canManage && <TableHead className="text-right">{t('actions')}</TableHead>}
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {variant.packs.map((pack) => (
                                                    <TableRow key={pack.id}>
                                                        <TableCell className="font-medium">{pack.name}</TableCell>
                                                        <TableCell className="text-right tabular-nums">
                                                            {pack.base_quantity_display}{' '}
                                                            <span className="text-muted-foreground text-xs">{variant.unit_code}</span>
                                                        </TableCell>
                                                        <TableCell className="text-right font-semibold tabular-nums">
                                                            {pack.price_formatted}
                                                        </TableCell>
                                                        <TableCell>
                                                            {pack.barcode ? (
                                                                <span className="text-muted-foreground inline-flex items-center gap-1.5 font-mono text-xs tabular-nums">
                                                                    <Barcode className="size-3.5" />
                                                                    {pack.barcode}
                                                                </span>
                                                            ) : (
                                                                <span className="text-muted-foreground/60 text-xs">—</span>
                                                            )}
                                                        </TableCell>
                                                        <TableCell>
                                                            <StatusBadge
                                                                label={pack.is_active ? t('status_active') : t('status_inactive')}
                                                                tone={pack.is_active ? 'success' : 'neutral'}
                                                            />
                                                        </TableCell>
                                                        {canManage && (
                                                            <TableCell className="text-right">
                                                                <Button
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    onClick={() => openEditPackSheet(variant, pack)}
                                                                >
                                                                    <Pencil className="size-3.5" />
                                                                    {t('edit')}
                                                                </Button>
                                                            </TableCell>
                                                        )}
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            {/* Edit Product Sheet */}
            <Sheet open={productSheetOpen} onOpenChange={setProductSheetOpen}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[440px]">
                    <SheetHeader className="border-b px-5 py-4 text-left">
                        <SheetTitle className="text-base">{t('edit_product')}</SheetTitle>
                        <SheetDescription className="text-xs">{t('product_sheet_edit_desc')}</SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submitProduct} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="edit_product_name" className="text-xs font-medium">
                                    {t('product_name')}
                                </Label>
                                <Input
                                    id="edit_product_name"
                                    value={productForm.data.name}
                                    onChange={(e) => productForm.setData('name', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={productForm.errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="edit_product_name_ur" className="text-xs font-medium">
                                    {t('product_name_ur')}
                                </Label>
                                <Input
                                    id="edit_product_name_ur"
                                    dir="rtl"
                                    value={productForm.data.name_ur}
                                    onChange={(e) => productForm.setData('name_ur', e.target.value)}
                                    maxLength={255}
                                />
                                <InputError message={productForm.errors.name_ur} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="edit_product_category" className="text-xs font-medium">
                                    {t('product_category')}
                                </Label>
                                <Select
                                    value={productForm.data.category_id}
                                    onValueChange={(value) => productForm.setData('category_id', value)}
                                >
                                    <SelectTrigger id="edit_product_category">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories.map((category) => (
                                            <SelectItem key={category.id} value={String(category.id)}>
                                                {category.path_label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={productForm.errors.category_id} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="edit_product_code" className="text-xs font-medium">
                                    {t('product_code')}
                                </Label>
                                <Input
                                    id="edit_product_code"
                                    value={productForm.data.code}
                                    onChange={(e) => productForm.setData('code', e.target.value)}
                                    className="font-mono uppercase"
                                    required
                                    maxLength={64}
                                />
                                <InputError message={productForm.errors.code} />
                            </div>

                            <div className="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="edit_product_track_stock"
                                    checked={productForm.data.track_stock}
                                    onCheckedChange={(checked) => productForm.setData('track_stock', checked === true)}
                                />
                                <Label htmlFor="edit_product_track_stock" className="cursor-pointer text-xs font-medium">
                                    {t('product_track_stock')}
                                </Label>
                            </div>

                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="edit_product_is_active"
                                    checked={productForm.data.is_active}
                                    onCheckedChange={(checked) => productForm.setData('is_active', checked === true)}
                                />
                                <Label htmlFor="edit_product_is_active" className="cursor-pointer text-xs font-medium">
                                    {t('product_active')}
                                </Label>
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setProductSheetOpen(false)}
                                disabled={productForm.processing}
                            >
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={productForm.processing}>
                                {productForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                {productForm.processing ? t('saving') : t('save_product')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>

            {/* Create / Edit Variant Sheet */}
            <Sheet open={variantSheetOpen} onOpenChange={setVariantSheetOpen}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[440px]">
                    <SheetHeader className="border-b px-5 py-4 text-left">
                        <SheetTitle className="text-base">{editingVariant ? t('edit_variant') : t('add_variant')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {editingVariant ? t('variant_sheet_edit_desc') : t('variant_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submitVariant} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="variant_name" className="text-xs font-medium">
                                    {t('variant_name')}
                                </Label>
                                <Input
                                    id="variant_name"
                                    value={variantForm.data.name}
                                    onChange={(e) => variantForm.setData('name', e.target.value)}
                                    placeholder="Default"
                                    required
                                    maxLength={255}
                                />
                                <InputError message={variantForm.errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="variant_unit" className="text-xs font-medium">
                                    {t('variant_unit')}
                                </Label>
                                <Select
                                    value={variantForm.data.unit_id}
                                    onValueChange={(value) => variantForm.setData('unit_id', value)}
                                >
                                    <SelectTrigger id="variant_unit">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {units.map((unit) => (
                                            <SelectItem key={unit.id} value={String(unit.id)}>
                                                {unit.code} — {unit.name} ({unit.allows_decimal ? t('unit_mode_decimal') : t('unit_mode_whole')})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={variantForm.errors.unit_id} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="variant_reorder_level" className="text-xs font-medium">
                                    {t('variant_reorder_level')}
                                </Label>
                                <Input
                                    id="variant_reorder_level"
                                    type="text"
                                    inputMode="decimal"
                                    value={variantForm.data.reorder_level}
                                    onChange={(e) => variantForm.setData('reorder_level', e.target.value)}
                                    className="tabular-nums"
                                    placeholder="0"
                                />
                                <InputError message={variantForm.errors.reorder_level} />
                            </div>

                            <div className="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="variant_is_active"
                                    checked={variantForm.data.is_active}
                                    onCheckedChange={(checked) => variantForm.setData('is_active', checked === true)}
                                />
                                <Label htmlFor="variant_is_active" className="cursor-pointer text-xs font-medium">
                                    {t('variant_active')}
                                </Label>
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setVariantSheetOpen(false)}
                                disabled={variantForm.processing}
                            >
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={variantForm.processing}>
                                {variantForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                {variantForm.processing ? t('saving') : editingVariant ? t('save_variant') : t('create_variant')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>

            {/* Create / Edit Pack Size Sheet */}
            <Sheet open={packSheetOpen} onOpenChange={setPackSheetOpen}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[440px]">
                    <SheetHeader className="border-b px-5 py-4 text-left">
                        <SheetTitle className="text-base">{editingPack ? t('edit_pack') : t('add_pack')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {packVariant ? `${packVariant.name} (${packVariant.unit_code}) · ` : ''}
                            {editingPack ? t('pack_sheet_edit_desc') : t('pack_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submitPack} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="pack_name" className="text-xs font-medium">
                                    {t('pack_name')}
                                </Label>
                                <Input
                                    id="pack_name"
                                    value={packForm.data.name}
                                    onChange={(e) => packForm.setData('name', e.target.value)}
                                    placeholder="Single / Half Pack / Box"
                                    required
                                    maxLength={255}
                                />
                                <InputError message={packForm.errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="pack_base_quantity" className="text-xs font-medium">
                                    {t('pack_base_quantity')}
                                    {packVariant ? ` (${packVariant.unit_code})` : ''}
                                </Label>
                                <Input
                                    id="pack_base_quantity"
                                    type="text"
                                    inputMode="decimal"
                                    value={packForm.data.base_quantity}
                                    onChange={(e) => packForm.setData('base_quantity', e.target.value)}
                                    className="tabular-nums"
                                    placeholder="1"
                                    required
                                />
                                <p className="text-muted-foreground text-xs">{t('pack_base_quantity_hint')}</p>
                                <InputError message={packForm.errors.base_quantity} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="pack_price_pkr" className="text-xs font-medium">
                                    {t('pack_price_pkr')}
                                </Label>
                                <div className="relative">
                                    <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-xs font-medium">
                                        Rs
                                    </span>
                                    <Input
                                        id="pack_price_pkr"
                                        type="text"
                                        inputMode="decimal"
                                        value={packForm.data.price_pkr}
                                        onChange={(e) => packForm.setData('price_pkr', e.target.value)}
                                        className="pl-9 tabular-nums"
                                        placeholder="15.00"
                                        required
                                    />
                                </div>
                                <InputError message={packForm.errors.price_pkr} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="pack_barcode" className="text-xs font-medium">
                                    {t('pack_barcode')}
                                </Label>
                                <Input
                                    id="pack_barcode"
                                    value={packForm.data.barcode}
                                    onChange={(e) => packForm.setData('barcode', e.target.value)}
                                    className="font-mono tabular-nums"
                                    maxLength={128}
                                />
                                <InputError message={packForm.errors.barcode} />
                            </div>

                            <div className="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="pack_is_active"
                                    checked={packForm.data.is_active}
                                    onCheckedChange={(checked) => packForm.setData('is_active', checked === true)}
                                />
                                <Label htmlFor="pack_is_active" className="cursor-pointer text-xs font-medium">
                                    {t('pack_active')}
                                </Label>
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setPackSheetOpen(false)}
                                disabled={packForm.processing}
                            >
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={packForm.processing}>
                                {packForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                {packForm.processing ? t('saving') : editingPack ? t('save_pack') : t('create_pack')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
