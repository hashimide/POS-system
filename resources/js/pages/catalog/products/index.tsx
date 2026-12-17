import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { PaginationBar } from '@/components/pagination-bar';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type CategoryOption, type PaginatedData, type ProductRow } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Info, LoaderCircle, Package, Pencil, Plus, RotateCcw, Search } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface ProductsFilters {
    search: string;
    category_id: string;
    status: string;
}

interface ProductsPageProps {
    products: PaginatedData<ProductRow>;
    categories: CategoryOption[];
    filters: ProductsFilters;
    canManage: boolean;
}

type ProductFormData = {
    category_id: string;
    code: string;
    name: string;
    name_ur: string;
    track_stock: boolean;
    is_active: boolean;
    redirect_to: 'index' | 'show';
};

const emptyForm: ProductFormData = {
    category_id: '',
    code: '',
    name: '',
    name_ur: '',
    track_stock: true,
    is_active: true,
    redirect_to: 'index',
};

export default function ProductsIndex({ products, categories, filters, canManage }: ProductsPageProps) {
    const { t } = useTranslations();
    const [searchText, setSearchText] = useState(filters.search);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editingProduct, setEditingProduct] = useState<ProductRow | null>(null);

    useEffect(() => {
        setSearchText(filters.search);
    }, [filters.search]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('products_title', 'Products'), href: '/catalog/products' },
    ];

    const { data, setData, post, patch, processing, errors, clearErrors } = useForm<ProductFormData>(emptyForm);

    const hasActiveFilters = Boolean(filters.search || filters.category_id || (filters.status && filters.status !== 'all'));

    const applyFilters = (next: Partial<ProductsFilters>) => {
        const merged: ProductsFilters = {
            search: next.search ?? searchText,
            category_id: next.category_id ?? filters.category_id,
            status: next.status ?? filters.status,
        };

        const query: Record<string, string> = {};
        if (merged.search.trim()) query.search = merged.search.trim();
        if (merged.category_id) query.category_id = merged.category_id;
        if (merged.status && merged.status !== 'all') query.status = merged.status;

        router.get(route('catalog.products.index'), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilters = () => {
        setSearchText('');
        router.get(route('catalog.products.index'), {}, { preserveState: true, replace: true });
    };

    const openCreateSheet = () => {
        setEditingProduct(null);
        clearErrors();
        setData({
            ...emptyForm,
            category_id: categories[0] ? String(categories[0].id) : '',
        });
        setSheetOpen(true);
    };

    const openEditSheet = (product: ProductRow) => {
        setEditingProduct(product);
        clearErrors();
        setData({
            category_id: String(product.category_id),
            code: product.code,
            name: product.name,
            name_ur: product.name_ur ?? '',
            track_stock: product.track_stock,
            is_active: product.is_active,
            redirect_to: 'index',
        });
        setSheetOpen(true);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => setSheetOpen(false),
        };

        if (editingProduct) {
            patch(route('catalog.products.update', editingProduct.id), options);
            return;
        }

        post(route('catalog.products.store'), options);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('products_title', 'Products')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('products_title', 'Products')}
                    description={t('products_description')}
                    actions={
                        canManage ? (
                            <Button onClick={openCreateSheet}>
                                <Plus className="size-4" />
                                {t('add_product')}
                            </Button>
                        ) : null
                    }
                />

                {!canManage && (
                    <div className="bg-info-subtle text-info border-info/20 flex items-center gap-2 rounded-lg border px-3 py-2 text-xs">
                        <Info className="size-4 shrink-0" />
                        <span>{t('catalog_read_only_hint')}</span>
                    </div>
                )}

                <Card className="p-3">
                    <div className="flex flex-col gap-2 lg:flex-row lg:items-center">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                applyFilters({ search: searchText });
                            }}
                            className="relative flex-1"
                        >
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                            <Input
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder={t('product_search_placeholder')}
                                aria-label={t('search')}
                                className="pl-8"
                            />
                        </form>

                        <div className="grid grid-cols-2 gap-2 sm:flex sm:items-center">
                            <Select
                                value={filters.category_id || 'all'}
                                onValueChange={(value) => applyFilters({ category_id: value === 'all' ? '' : value })}
                            >
                                <SelectTrigger className="w-full sm:w-[190px]" aria-label={t('product_category')}>
                                    <SelectValue placeholder={t('filter_all_categories')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('filter_all_categories')}</SelectItem>
                                    {categories.map((category) => (
                                        <SelectItem key={category.id} value={String(category.id)}>
                                            {category.path_label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select value={filters.status || 'all'} onValueChange={(value) => applyFilters({ status: value })}>
                                <SelectTrigger className="w-full sm:w-[130px]" aria-label={t('branch_status')}>
                                    <SelectValue placeholder={t('filter_all_statuses')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('filter_all_statuses')}</SelectItem>
                                    <SelectItem value="active">{t('status_active')}</SelectItem>
                                    <SelectItem value="inactive">{t('status_inactive')}</SelectItem>
                                </SelectContent>
                            </Select>

                            {hasActiveFilters && (
                                <Button type="button" variant="outline" size="sm" onClick={resetFilters} className="h-9">
                                    <RotateCcw className="size-3.5" />
                                    {t('reset_filters')}
                                </Button>
                            )}
                        </div>
                    </div>
                </Card>

                {products.data.length === 0 ? (
                    <EmptyState
                        icon={Package}
                        title={t('products_empty_title')}
                        description={t('products_empty_desc')}
                        action={
                            hasActiveFilters ? (
                                <Button variant="outline" size="sm" onClick={resetFilters}>
                                    <RotateCcw className="size-3.5" />
                                    {t('reset_filters')}
                                </Button>
                            ) : canManage ? (
                                <Button size="sm" onClick={openCreateSheet}>
                                    <Plus className="size-3.5" />
                                    {t('add_product')}
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>{t('product_code')}</TableHead>
                                    <TableHead>{t('product_name')}</TableHead>
                                    <TableHead>{t('product_category')}</TableHead>
                                    <TableHead className="text-right">{t('product_variants_packs')}</TableHead>
                                    <TableHead>{t('branch_status')}</TableHead>
                                    <TableHead className="text-right">{t('actions')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {products.data.map((product) => (
                                    <TableRow key={product.id}>
                                        <TableCell className="font-mono text-xs font-semibold tabular-nums">{product.code}</TableCell>
                                        <TableCell>
                                            <div className="min-w-0">
                                                <Link
                                                    href={route('catalog.products.show', product.id)}
                                                    className="text-foreground hover:text-primary font-medium transition-colors"
                                                >
                                                    {product.name}
                                                </Link>
                                                {product.name_ur && (
                                                    <p className="text-muted-foreground truncate text-xs" dir="rtl">
                                                        {product.name_ur}
                                                    </p>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground text-xs">{product.category_name}</TableCell>
                                        <TableCell className="text-right text-xs font-medium tabular-nums">
                                            {product.variants_count} / {product.packs_count}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <StatusBadge
                                                    label={product.is_active ? t('status_active') : t('status_inactive')}
                                                    tone={product.is_active ? 'success' : 'neutral'}
                                                />
                                                {!product.track_stock && (
                                                    <StatusBadge label={t('product_untracked')} tone="warning" showDot={false} />
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="inline-flex items-center justify-end gap-1">
                                                <Button variant="outline" size="sm" asChild>
                                                    <Link href={route('catalog.products.show', product.id)}>
                                                        {t('product_manage')}
                                                        <ArrowRight className="size-3.5" />
                                                    </Link>
                                                </Button>
                                                {canManage && (
                                                    <Button variant="ghost" size="sm" onClick={() => openEditSheet(product)}>
                                                        <Pencil className="size-3.5" />
                                                        {t('edit')}
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>

                        <PaginationBar paginated={products} />
                    </Card>
                )}
            </div>

            <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[440px]">
                    <SheetHeader className="border-b px-5 py-4 text-left">
                        <SheetTitle className="text-base">{editingProduct ? t('edit_product') : t('add_product')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {editingProduct ? t('product_sheet_edit_desc') : t('product_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="product_name" className="text-xs font-medium">
                                    {t('product_name')}
                                </Label>
                                <Input
                                    id="product_name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="product_name_ur" className="text-xs font-medium">
                                    {t('product_name_ur')}
                                </Label>
                                <Input
                                    id="product_name_ur"
                                    dir="rtl"
                                    value={data.name_ur}
                                    onChange={(e) => setData('name_ur', e.target.value)}
                                    maxLength={255}
                                />
                                <InputError message={errors.name_ur} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="product_category" className="text-xs font-medium">
                                    {t('product_category')}
                                </Label>
                                <Select value={data.category_id} onValueChange={(value) => setData('category_id', value)}>
                                    <SelectTrigger id="product_category">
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
                                <InputError message={errors.category_id} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="product_code" className="text-xs font-medium">
                                    {t('product_code')}
                                </Label>
                                <Input
                                    id="product_code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    className="font-mono uppercase"
                                    placeholder="PRD-0001"
                                    required={Boolean(editingProduct)}
                                    maxLength={64}
                                />
                                {!editingProduct && <p className="text-muted-foreground text-xs">{t('product_code_auto_hint')}</p>}
                                <InputError message={errors.code} />
                            </div>

                            <div className="space-y-1 pt-1">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="product_track_stock"
                                        checked={data.track_stock}
                                        onCheckedChange={(checked) => setData('track_stock', checked === true)}
                                    />
                                    <Label htmlFor="product_track_stock" className="cursor-pointer text-xs font-medium">
                                        {t('product_track_stock')}
                                    </Label>
                                </div>
                                <p className="text-muted-foreground text-xs">{t('product_track_stock_hint')}</p>
                            </div>

                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="product_is_active"
                                    checked={data.is_active}
                                    onCheckedChange={(checked) => setData('is_active', checked === true)}
                                />
                                <Label htmlFor="product_is_active" className="cursor-pointer text-xs font-medium">
                                    {t('product_active')}
                                </Label>
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button type="button" variant="outline" onClick={() => setSheetOpen(false)} disabled={processing}>
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                {processing ? t('saving') : editingProduct ? t('save_product') : t('create_product')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
