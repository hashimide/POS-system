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
import { Textarea } from '@/components/ui/textarea';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Building2, Clock, Info, LoaderCircle, Pencil, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface BranchRow {
    id: number;
    name: string;
    address: string | null;
    timezone: string;
    receipt_header: string | null;
    receipt_footer: string | null;
    is_active: boolean;
    users_count: number;
}

interface BranchesPageProps {
    branches: BranchRow[];
    timezones: string[];
    canCreate: boolean;
    canEdit: boolean;
}

type BranchFormData = {
    name: string;
    address: string;
    timezone: string;
    receipt_header: string;
    receipt_footer: string;
    is_active: boolean;
};

const emptyForm: BranchFormData = {
    name: '',
    address: '',
    timezone: 'Asia/Karachi',
    receipt_header: '',
    receipt_footer: '',
    is_active: true,
};

export default function BranchesIndex({ branches, timezones, canCreate, canEdit }: BranchesPageProps) {
    const { t } = useTranslations();
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editingBranch, setEditingBranch] = useState<BranchRow | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('branches_title', 'Branches'), href: '/admin/branches' },
    ];

    const { data, setData, post, patch, processing, errors, clearErrors } = useForm<BranchFormData>(emptyForm);

    const openCreateSheet = () => {
        setEditingBranch(null);
        clearErrors();
        setData({ ...emptyForm });
        setSheetOpen(true);
    };

    const openEditSheet = (branch: BranchRow) => {
        setEditingBranch(branch);
        clearErrors();
        setData({
            name: branch.name,
            address: branch.address ?? '',
            timezone: branch.timezone,
            receipt_header: branch.receipt_header ?? '',
            receipt_footer: branch.receipt_footer ?? '',
            is_active: branch.is_active,
        });
        setSheetOpen(true);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setSheetOpen(false);
            },
        };

        if (editingBranch) {
            patch(route('admin.branches.update', editingBranch.id), options);
            return;
        }

        post(route('admin.branches.store'), options);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('branches_title', 'Branches')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('branches_title', 'Branches')}
                    description={t('branches_description')}
                    actions={
                        canCreate ? (
                            <Button onClick={openCreateSheet}>
                                <Plus className="size-4" />
                                {t('add_branch')}
                            </Button>
                        ) : null
                    }
                />

                {!canCreate && (
                    <div className="bg-info-subtle text-info border-info/20 flex items-center gap-2 rounded-lg border px-3 py-2 text-xs">
                        <Info className="size-4 shrink-0" />
                        <span>{t('branch_read_only_hint')}</span>
                    </div>
                )}

                {branches.length === 0 ? (
                    <EmptyState
                        icon={Building2}
                        title={t('branches_empty_title')}
                        description={t('branches_empty_desc')}
                        action={
                            canCreate ? (
                                <Button size="sm" onClick={openCreateSheet}>
                                    <Plus className="size-3.5" />
                                    {t('add_branch')}
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>{t('branch_name')}</TableHead>
                                    <TableHead>{t('branch_timezone')}</TableHead>
                                    <TableHead className="text-right">{t('branch_staff_count')}</TableHead>
                                    <TableHead>{t('branch_status')}</TableHead>
                                    {canEdit && <TableHead className="text-right">{t('actions')}</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {branches.map((branch) => (
                                    <TableRow key={branch.id}>
                                        <TableCell>
                                            <div className="min-w-0">
                                                <p className="text-foreground font-medium">{branch.name}</p>
                                                {branch.address && (
                                                    <p className="text-muted-foreground max-w-md truncate text-xs">{branch.address}</p>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <span className="text-muted-foreground inline-flex items-center gap-1.5 font-mono text-xs">
                                                <Clock className="size-3" />
                                                {branch.timezone}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">{branch.users_count}</TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                label={branch.is_active ? t('status_active') : t('status_inactive')}
                                                tone={branch.is_active ? 'success' : 'neutral'}
                                            />
                                        </TableCell>
                                        {canEdit && (
                                            <TableCell className="text-right">
                                                <Button variant="ghost" size="sm" onClick={() => openEditSheet(branch)}>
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
                        <SheetTitle className="text-base">{editingBranch ? t('edit_branch') : t('add_branch')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {editingBranch ? t('branch_sheet_edit_desc') : t('branch_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="branch_name" className="text-xs font-medium">
                                    {t('branch_name')}
                                </Label>
                                <Input
                                    id="branch_name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="branch_address" className="text-xs font-medium">
                                    {t('branch_address')}
                                </Label>
                                <Input
                                    id="branch_address"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                />
                                <InputError message={errors.address} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="branch_timezone" className="text-xs font-medium">
                                    {t('branch_timezone')}
                                </Label>
                                <Select value={data.timezone} onValueChange={(value) => setData('timezone', value)}>
                                    <SelectTrigger id="branch_timezone">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {timezones.map((tz) => (
                                            <SelectItem key={tz} value={tz}>
                                                {tz}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.timezone} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="branch_receipt_header" className="text-xs font-medium">
                                    {t('branch_receipt_header')}
                                </Label>
                                <Textarea
                                    id="branch_receipt_header"
                                    value={data.receipt_header}
                                    onChange={(e) => setData('receipt_header', e.target.value)}
                                    rows={2}
                                />
                                <InputError message={errors.receipt_header} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="branch_receipt_footer" className="text-xs font-medium">
                                    {t('branch_receipt_footer')}
                                </Label>
                                <Textarea
                                    id="branch_receipt_footer"
                                    value={data.receipt_footer}
                                    onChange={(e) => setData('receipt_footer', e.target.value)}
                                    rows={2}
                                />
                                <InputError message={errors.receipt_footer} />
                            </div>

                            <div className="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="branch_is_active"
                                    checked={data.is_active}
                                    onCheckedChange={(checked) => setData('is_active', checked === true)}
                                />
                                <Label htmlFor="branch_is_active" className="cursor-pointer text-xs font-medium">
                                    {t('branch_active')}
                                </Label>
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button type="button" variant="outline" onClick={() => setSheetOpen(false)} disabled={processing}>
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                {processing ? t('saving') : editingBranch ? t('save_branch') : t('create_branch')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
