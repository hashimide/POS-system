import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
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
import { type BreadcrumbItem, type UnitRow } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Info, LoaderCircle, Pencil, Plus, RotateCcw, Ruler, Search } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface UnitsPageProps {
    units: UnitRow[];
    filters: {
        search: string;
        mode: string;
    };
    canManage: boolean;
}

type UnitFormData = {
    code: string;
    name: string;
    allows_decimal: boolean;
};

const emptyForm: UnitFormData = {
    code: '',
    name: '',
    allows_decimal: false,
};

export default function UnitsIndex({ units, filters, canManage }: UnitsPageProps) {
    const { t } = useTranslations();
    const [searchText, setSearchText] = useState(filters.search);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editingUnit, setEditingUnit] = useState<UnitRow | null>(null);

    useEffect(() => {
        setSearchText(filters.search);
    }, [filters.search]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('units_title', 'Units of Measure'), href: '/catalog/units' },
    ];

    const { data, setData, post, patch, processing, errors, clearErrors } = useForm<UnitFormData>(emptyForm);

    const hasActiveFilters = Boolean(filters.search || (filters.mode && filters.mode !== 'all'));

    const applyFilters = (next: Partial<{ search: string; mode: string }>) => {
        const merged = {
            search: next.search ?? searchText,
            mode: next.mode ?? filters.mode,
        };

        const query: Record<string, string> = {};
        if (merged.search.trim()) query.search = merged.search.trim();
        if (merged.mode && merged.mode !== 'all') query.mode = merged.mode;

        router.get(route('catalog.units.index'), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilters = () => {
        setSearchText('');
        router.get(route('catalog.units.index'), {}, { preserveState: true, replace: true });
    };

    const openCreateSheet = () => {
        setEditingUnit(null);
        clearErrors();
        setData({ ...emptyForm });
        setSheetOpen(true);
    };

    const openEditSheet = (unit: UnitRow) => {
        setEditingUnit(unit);
        clearErrors();
        setData({
            code: unit.code,
            name: unit.name,
            allows_decimal: unit.allows_decimal,
        });
        setSheetOpen(true);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => setSheetOpen(false),
        };

        if (editingUnit) {
            patch(route('catalog.units.update', editingUnit.id), options);
            return;
        }

        post(route('catalog.units.store'), options);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('units_title', 'Units of Measure')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('units_title', 'Units of Measure')}
                    description={t('units_description')}
                    actions={
                        canManage ? (
                            <Button onClick={openCreateSheet}>
                                <Plus className="size-4" />
                                {t('add_unit')}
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
                                applyFilters({ search: searchText });
                            }}
                            className="relative flex-1"
                        >
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                            <Input
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder={t('unit_search_placeholder')}
                                aria-label={t('search')}
                                className="pl-8"
                            />
                        </form>

                        <Select value={filters.mode || 'all'} onValueChange={(value) => applyFilters({ mode: value })}>
                            <SelectTrigger className="w-full sm:w-[150px]" aria-label={t('unit_mode')}>
                                <SelectValue placeholder={t('filter_all_modes')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('filter_all_modes')}</SelectItem>
                                <SelectItem value="decimal">{t('unit_mode_decimal')}</SelectItem>
                                <SelectItem value="whole">{t('unit_mode_whole')}</SelectItem>
                            </SelectContent>
                        </Select>

                        {hasActiveFilters && (
                            <Button type="button" variant="outline" size="sm" onClick={resetFilters} className="h-9">
                                <RotateCcw className="size-3.5" />
                                {t('reset_filters')}
                            </Button>
                        )}
                    </div>
                </Card>

                {units.length === 0 ? (
                    <EmptyState
                        icon={Ruler}
                        title={t('units_empty_title')}
                        description={t('units_empty_desc')}
                        action={
                            hasActiveFilters ? (
                                <Button variant="outline" size="sm" onClick={resetFilters}>
                                    <RotateCcw className="size-3.5" />
                                    {t('reset_filters')}
                                </Button>
                            ) : canManage ? (
                                <Button size="sm" onClick={openCreateSheet}>
                                    <Plus className="size-3.5" />
                                    {t('add_unit')}
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>{t('unit_code')}</TableHead>
                                    <TableHead>{t('unit_name')}</TableHead>
                                    <TableHead>{t('unit_mode')}</TableHead>
                                    <TableHead className="text-right">{t('unit_variants_count')}</TableHead>
                                    {canManage && <TableHead className="text-right">{t('actions')}</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {units.map((unit) => (
                                    <TableRow key={unit.id}>
                                        <TableCell className="font-mono text-xs font-semibold tabular-nums">{unit.code}</TableCell>
                                        <TableCell className="font-medium">{unit.name}</TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                label={unit.allows_decimal ? t('unit_mode_decimal') : t('unit_mode_whole')}
                                                tone={unit.allows_decimal ? 'info' : 'neutral'}
                                                showDot={false}
                                            />
                                        </TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">{unit.variants_count}</TableCell>
                                        {canManage && (
                                            <TableCell className="text-right">
                                                <Button variant="ghost" size="sm" onClick={() => openEditSheet(unit)}>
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
                        <SheetTitle className="text-base">{editingUnit ? t('edit_unit') : t('add_unit')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {editingUnit ? t('unit_sheet_edit_desc') : t('unit_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="unit_code" className="text-xs font-medium">
                                    {t('unit_code')}
                                </Label>
                                <Input
                                    id="unit_code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    placeholder="pcs"
                                    className="font-mono"
                                    required
                                    maxLength={32}
                                />
                                <InputError message={errors.code} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="unit_name" className="text-xs font-medium">
                                    {t('unit_name')}
                                </Label>
                                <Input
                                    id="unit_name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Pieces"
                                    required
                                    maxLength={100}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="space-y-1.5 pt-1">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="unit_allows_decimal"
                                        checked={data.allows_decimal}
                                        onCheckedChange={(checked) => setData('allows_decimal', checked === true)}
                                    />
                                    <Label htmlFor="unit_allows_decimal" className="cursor-pointer text-xs font-medium">
                                        {t('unit_allows_decimal')}
                                    </Label>
                                </div>
                                <p className="text-muted-foreground text-xs">{t('unit_allows_decimal_hint')}</p>
                                <InputError message={errors.allows_decimal} />
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button type="button" variant="outline" onClick={() => setSheetOpen(false)} disabled={processing}>
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                {processing ? t('saving') : editingUnit ? t('save_unit') : t('create_unit')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
