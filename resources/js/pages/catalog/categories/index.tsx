import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type CategoryOption, type CategoryRow } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FolderTree, Info, LoaderCircle, Pencil, Plus, RotateCcw, Search } from 'lucide-react';
import { type FormEventHandler, useEffect, useMemo, useState } from 'react';

interface CategoriesPageProps {
    categories: CategoryRow[];
    parentOptions: CategoryOption[];
    filters: {
        search: string;
    };
    canManage: boolean;
}

type CategoryFormData = {
    name: string;
    parent_id: string;
};

const emptyForm: CategoryFormData = {
    name: '',
    parent_id: 'none',
};

function collectExcludedParentIds(editingId: number, options: CategoryOption[]): Set<number> {
    const excluded = new Set<number>([editingId]);
    let grew = true;

    while (grew) {
        grew = false;
        for (const option of options) {
            if (option.parent_id !== null && excluded.has(option.parent_id) && !excluded.has(option.id)) {
                excluded.add(option.id);
                grew = true;
            }
        }
    }

    return excluded;
}

export default function CategoriesIndex({ categories, parentOptions, filters, canManage }: CategoriesPageProps) {
    const { t } = useTranslations();
    const [searchText, setSearchText] = useState(filters.search);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editingCategory, setEditingCategory] = useState<CategoryRow | null>(null);

    useEffect(() => {
        setSearchText(filters.search);
    }, [filters.search]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('categories_title', 'Categories'), href: '/catalog/categories' },
    ];

    const { data, setData, post, patch, processing, errors, clearErrors } = useForm<CategoryFormData>(emptyForm);

    const selectableParents = useMemo(() => {
        if (!editingCategory) {
            return parentOptions;
        }

        const excluded = collectExcludedParentIds(editingCategory.id, parentOptions);
        return parentOptions.filter((option) => !excluded.has(option.id));
    }, [editingCategory, parentOptions]);

    const applySearch = (value: string) => {
        const query: Record<string, string> = {};
        if (value.trim()) {
            query.search = value.trim();
        }

        router.get(route('catalog.categories.index'), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilters = () => {
        setSearchText('');
        router.get(route('catalog.categories.index'), {}, { preserveState: true, replace: true });
    };

    const openCreateSheet = () => {
        setEditingCategory(null);
        clearErrors();
        setData({ ...emptyForm });
        setSheetOpen(true);
    };

    const openEditSheet = (category: CategoryRow) => {
        setEditingCategory(category);
        clearErrors();
        setData({
            name: category.name,
            parent_id: category.parent_id ? String(category.parent_id) : 'none',
        });
        setSheetOpen(true);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => setSheetOpen(false),
        };

        if (editingCategory) {
            patch(route('catalog.categories.update', editingCategory.id), options);
            return;
        }

        post(route('catalog.categories.store'), options);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('categories_title', 'Categories')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('categories_title', 'Categories')}
                    description={t('categories_description')}
                    actions={
                        canManage ? (
                            <Button onClick={openCreateSheet}>
                                <Plus className="size-4" />
                                {t('add_category')}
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
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                applySearch(searchText);
                            }}
                            className="relative flex-1"
                        >
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                            <Input
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder={t('category_search_placeholder')}
                                aria-label={t('search')}
                                className="pl-8"
                            />
                        </form>
                        {filters.search && (
                            <Button type="button" variant="outline" size="sm" onClick={resetFilters} className="h-9">
                                <RotateCcw className="size-3.5" />
                                {t('reset_filters')}
                            </Button>
                        )}
                    </div>
                </Card>

                {categories.length === 0 ? (
                    <EmptyState
                        icon={FolderTree}
                        title={t('categories_empty_title')}
                        description={t('categories_empty_desc')}
                        action={
                            filters.search ? (
                                <Button variant="outline" size="sm" onClick={resetFilters}>
                                    <RotateCcw className="size-3.5" />
                                    {t('reset_filters')}
                                </Button>
                            ) : canManage ? (
                                <Button size="sm" onClick={openCreateSheet}>
                                    <Plus className="size-3.5" />
                                    {t('add_category')}
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>{t('category_name')}</TableHead>
                                    <TableHead>{t('category_parent')}</TableHead>
                                    <TableHead className="text-right">{t('category_products_count')}</TableHead>
                                    {canManage && <TableHead className="text-right">{t('actions')}</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {categories.map((category) => (
                                    <TableRow key={category.id}>
                                        <TableCell>
                                            <div className="flex items-center gap-2" style={{ paddingLeft: `${Math.min(category.depth, 4) * 16}px` }}>
                                                {category.depth > 0 && <span className="text-muted-foreground/60 text-xs">└</span>}
                                                <div className="min-w-0">
                                                    <p className="text-foreground font-medium">{category.name}</p>
                                                    {category.depth > 0 && (
                                                        <p className="text-muted-foreground truncate text-xs">{category.path_label}</p>
                                                    )}
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground text-xs">
                                            {category.parent_name ?? t('category_parent_none')}
                                        </TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">{category.products_count}</TableCell>
                                        {canManage && (
                                            <TableCell className="text-right">
                                                <Button variant="ghost" size="sm" onClick={() => openEditSheet(category)}>
                                                    <Pencil className="size-3.5" />
                                                    {t('edit')}
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                )}
            </div>

            <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[440px]">
                    <SheetHeader className="border-b px-5 py-4 text-left">
                        <SheetTitle className="text-base">{editingCategory ? t('edit_category') : t('add_category')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {editingCategory ? t('category_sheet_edit_desc') : t('category_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="category_name" className="text-xs font-medium">
                                    {t('category_name')}
                                </Label>
                                <Input
                                    id="category_name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="category_parent" className="text-xs font-medium">
                                    {t('category_parent')}
                                </Label>
                                <Select value={data.parent_id} onValueChange={(value) => setData('parent_id', value)}>
                                    <SelectTrigger id="category_parent">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">{t('category_parent_none')}</SelectItem>
                                        {selectableParents.map((option) => (
                                            <SelectItem key={option.id} value={String(option.id)}>
                                                {option.path_label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.parent_id} />
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button type="button" variant="outline" onClick={() => setSheetOpen(false)} disabled={processing}>
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                {processing ? t('saving') : editingCategory ? t('save_category') : t('create_category')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
