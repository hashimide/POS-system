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
import { Textarea } from '@/components/ui/textarea';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PaginatedData, type VendorRow } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Phone, Plus, RotateCcw, Search, Truck } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface VendorsFilters {
    search: string;
    status: string;
}

interface VendorsPageProps {
    vendors: PaginatedData<VendorRow>;
    filters: VendorsFilters;
    canManage: boolean;
}

type VendorFormData = {
    code: string;
    name: string;
    phone: string;
    address: string;
    is_active: boolean;
};

const emptyForm: VendorFormData = {
    code: '',
    name: '',
    phone: '',
    address: '',
    is_active: true,
};

export default function VendorsIndex({ vendors, filters, canManage }: VendorsPageProps) {
    const { t } = useTranslations();
    const [searchText, setSearchText] = useState(filters.search);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editingVendor, setEditingVendor] = useState<VendorRow | null>(null);

    useEffect(() => {
        setSearchText(filters.search);
    }, [filters.search]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('vendors_title', 'Vendors'), href: '/vendors' },
    ];

    const { data, setData, post, patch, processing, errors, clearErrors } = useForm<VendorFormData>(emptyForm);

    const hasActiveFilters = Boolean(filters.search || (filters.status && filters.status !== 'all'));

    const applyFilters = (next: Partial<VendorsFilters>) => {
        const merged: VendorsFilters = {
            search: next.search ?? searchText,
            status: next.status ?? filters.status,
        };

        const query: Record<string, string> = {};
        if (merged.search.trim()) query.search = merged.search.trim();
        if (merged.status && merged.status !== 'all') query.status = merged.status;

        router.get(route('vendors.index'), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilters = () => {
        setSearchText('');
        router.get(route('vendors.index'), {}, { preserveState: true, replace: true });
    };

    const openCreateSheet = () => {
        setEditingVendor(null);
        clearErrors();
        setData({ ...emptyForm });
        setSheetOpen(true);
    };

    const openEditSheet = (vendor: VendorRow) => {
        setEditingVendor(vendor);
        clearErrors();
        setData({
            code: vendor.code,
            name: vendor.name,
            phone: vendor.phone ?? '',
            address: vendor.address ?? '',
            is_active: vendor.is_active,
        });
        setSheetOpen(true);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => setSheetOpen(false),
        };

        if (editingVendor) {
            patch(route('vendors.update', editingVendor.id), options);
            return;
        }

        post(route('vendors.store'), options);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('vendors_title', 'Vendors')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('vendors_title', 'Vendors')}
                    description={t('vendors_description')}
                    actions={
                        canManage ? (
                            <Button onClick={openCreateSheet}>
                                <Plus className="size-4" />
                                {t('add_vendor')}
                            </Button>
                        ) : null
                    }
                />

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
                                placeholder={t('vendor_search_placeholder')}
                                aria-label={t('search')}
                                className="pl-8"
                            />
                        </form>

                        <Select value={filters.status || 'all'} onValueChange={(value) => applyFilters({ status: value })}>
                            <SelectTrigger className="w-full sm:w-[140px]" aria-label={t('branch_status')}>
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
                </Card>

                {vendors.data.length === 0 ? (
                    <EmptyState
                        icon={Truck}
                        title={t('vendors_empty_title')}
                        description={t('vendors_empty_desc')}
                        action={
                            hasActiveFilters ? (
                                <Button variant="outline" size="sm" onClick={resetFilters}>
                                    <RotateCcw className="size-3.5" />
                                    {t('reset_filters')}
                                </Button>
                            ) : canManage ? (
                                <Button size="sm" onClick={openCreateSheet}>
                                    <Plus className="size-3.5" />
                                    {t('add_vendor')}
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>{t('vendor_code')}</TableHead>
                                    <TableHead>{t('vendor_name')}</TableHead>
                                    <TableHead>{t('vendor_phone')}</TableHead>
                                    <TableHead>{t('branch_status')}</TableHead>
                                    {canManage && <TableHead className="text-right">{t('actions')}</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {vendors.data.map((vendor) => (
                                    <TableRow key={vendor.id}>
                                        <TableCell className="font-mono text-xs font-semibold tabular-nums">{vendor.code}</TableCell>
                                        <TableCell>
                                            <div className="min-w-0">
                                                <p className="text-foreground font-medium">{vendor.name}</p>
                                                {vendor.address && (
                                                    <p className="text-muted-foreground max-w-md truncate text-xs">{vendor.address}</p>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {vendor.phone ? (
                                                <span className="text-muted-foreground inline-flex items-center gap-1.5 text-xs tabular-nums">
                                                    <Phone className="size-3" />
                                                    {vendor.phone}
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground/60 text-xs">—</span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                label={vendor.is_active ? t('status_active') : t('status_inactive')}
                                                tone={vendor.is_active ? 'success' : 'neutral'}
                                            />
                                        </TableCell>
                                        {canManage && (
                                            <TableCell className="text-right">
                                                <Button variant="ghost" size="sm" onClick={() => openEditSheet(vendor)}>
                                                    <Pencil className="size-3.5" />
                                                    {t('edit')}
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>

                        <PaginationBar paginated={vendors} />
                    </Card>
                )}
            </div>

            <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[440px]">
                    <SheetHeader className="border-b px-5 py-4 text-left">
                        <SheetTitle className="text-base">{editingVendor ? t('edit_vendor') : t('add_vendor')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {editingVendor ? t('vendor_sheet_edit_desc') : t('vendor_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="vendor_name" className="text-xs font-medium">
                                    {t('vendor_name')}
                                </Label>
                                <Input
                                    id="vendor_name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="vendor_code" className="text-xs font-medium">
                                    {t('vendor_code')}
                                </Label>
                                <Input
                                    id="vendor_code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    className="font-mono uppercase"
                                    placeholder="VND-0001"
                                    required={Boolean(editingVendor)}
                                    maxLength={64}
                                />
                                {!editingVendor && <p className="text-muted-foreground text-xs">{t('vendor_code_auto_hint')}</p>}
                                <InputError message={errors.code} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="vendor_phone" className="text-xs font-medium">
                                    {t('vendor_phone')}
                                </Label>
                                <Input
                                    id="vendor_phone"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    className="tabular-nums"
                                    maxLength={64}
                                />
                                <InputError message={errors.phone} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="vendor_address" className="text-xs font-medium">
                                    {t('vendor_address')}
                                </Label>
                                <Textarea
                                    id="vendor_address"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                    rows={3}
                                    maxLength={1000}
                                />
                                <InputError message={errors.address} />
                            </div>

                            <div className="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="vendor_is_active"
                                    checked={data.is_active}
                                    onCheckedChange={(checked) => setData('is_active', checked === true)}
                                />
                                <Label htmlFor="vendor_is_active" className="cursor-pointer text-xs font-medium">
                                    {t('vendor_active')}
                                </Label>
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button type="button" variant="outline" onClick={() => setSheetOpen(false)} disabled={processing}>
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                {processing ? t('saving') : editingVendor ? t('save_vendor') : t('create_vendor')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
