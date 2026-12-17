import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type UserRole } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, RotateCcw, Search, ShieldAlert, UserCheck, UserMinus, Users } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface StaffRow {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    branch_id: number | null;
    branch_name: string | null;
    is_active: boolean;
    is_self: boolean;
    is_sole_active_owner: boolean;
    can_deactivate: boolean;
    can_activate: boolean;
}

interface BranchOption {
    id: number;
    name: string;
    is_active: boolean;
}

interface StaffFilters {
    search: string;
    role: string;
    branch_id: string;
    status: string;
}

interface StaffPageProps {
    staff: StaffRow[];
    branches: BranchOption[];
    filters: StaffFilters;
    activeOwnerCount: number;
}

type StaffFormData = {
    name: string;
    email: string;
    role: UserRole;
    branch_id: string;
    password: string;
};

const emptyForm: StaffFormData = {
    name: '',
    email: '',
    role: 'cashier',
    branch_id: '',
    password: '',
};

function roleLabelKey(role: UserRole): string {
    switch (role) {
        case 'shop_owner':
            return 'role_shop_owner';
        case 'manager':
            return 'role_manager';
        case 'cashier':
            return 'role_cashier';
    }
}

export default function StaffIndex({ staff, branches, filters }: StaffPageProps) {
    const { t } = useTranslations();

    const [searchText, setSearchText] = useState(filters.search);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editingMember, setEditingMember] = useState<StaffRow | null>(null);
    const [statusDialogTarget, setStatusDialogTarget] = useState<{ member: StaffRow; action: 'deactivate' | 'activate' } | null>(null);
    const [statusError, setStatusError] = useState<string | null>(null);
    const [statusSubmitting, setStatusSubmitting] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('staff_title', 'Staff'), href: '/admin/staff' },
    ];

    const { data, setData, post, patch, processing, errors, clearErrors } = useForm<StaffFormData>(emptyForm);

    const hasActiveFilters = Boolean(filters.search || filters.role || filters.branch_id || (filters.status && filters.status !== 'all'));

    const applyFilters = (next: Partial<StaffFilters>) => {
        const merged: StaffFilters = {
            search: next.search ?? searchText,
            role: next.role ?? filters.role,
            branch_id: next.branch_id ?? filters.branch_id,
            status: next.status ?? filters.status,
        };

        const query: Record<string, string> = {};
        if (merged.search.trim()) query.search = merged.search.trim();
        if (merged.role) query.role = merged.role;
        if (merged.branch_id) query.branch_id = merged.branch_id;
        if (merged.status && merged.status !== 'all') query.status = merged.status;

        router.get(route('admin.staff.index'), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilters = () => {
        setSearchText('');
        router.get(route('admin.staff.index'), {}, { preserveState: true, replace: true });
    };

    const openCreateSheet = () => {
        setEditingMember(null);
        clearErrors();
        const firstActiveBranch = branches.find((b) => b.is_active) ?? branches[0];
        setData({
            ...emptyForm,
            branch_id: firstActiveBranch ? String(firstActiveBranch.id) : '',
        });
        setSheetOpen(true);
    };

    const openEditSheet = (member: StaffRow) => {
        setEditingMember(member);
        clearErrors();
        setData({
            name: member.name,
            email: member.email,
            role: member.role,
            branch_id: member.branch_id ? String(member.branch_id) : 'none',
            password: '',
        });
        setSheetOpen(true);
    };

    const submitForm: FormEventHandler = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setSheetOpen(false);
            },
        };

        if (editingMember) {
            patch(route('admin.staff.update', editingMember.id), options);
            return;
        }

        post(route('admin.staff.store'), options);
    };

    const openStatusDialog = (member: StaffRow, action: 'deactivate' | 'activate') => {
        setStatusError(null);
        setStatusDialogTarget({ member, action });
    };

    const confirmStatusChange = () => {
        if (!statusDialogTarget) {
            return;
        }

        const { member, action } = statusDialogTarget;
        const targetRoute = action === 'deactivate' ? route('admin.staff.deactivate', member.id) : route('admin.staff.activate', member.id);

        setStatusSubmitting(true);
        setStatusError(null);

        router.post(
            targetRoute,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setStatusDialogTarget(null);
                },
                onError: (errs) => {
                    const first = Object.values(errs)[0];
                    setStatusError(typeof first === 'string' ? first : t('cannot_remove_last_owner'));
                },
                onFinish: () => {
                    setStatusSubmitting(false);
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('staff_title', 'Staff')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('staff_title', 'Staff')}
                    description={t('staff_description')}
                    actions={
                        <Button onClick={openCreateSheet}>
                            <Plus className="size-4" />
                            {t('add_staff')}
                        </Button>
                    }
                />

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
                                placeholder={t('staff_search_placeholder')}
                                aria-label={t('search')}
                                className="pl-8"
                            />
                        </form>

                        <div className="grid grid-cols-2 gap-2 sm:flex sm:items-center">
                            <Select value={filters.role || 'all'} onValueChange={(value) => applyFilters({ role: value === 'all' ? '' : value })}>
                                <SelectTrigger className="w-full sm:w-[140px]" aria-label={t('staff_role')}>
                                    <SelectValue placeholder={t('filter_all_roles')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('filter_all_roles')}</SelectItem>
                                    <SelectItem value="shop_owner">{t('role_shop_owner')}</SelectItem>
                                    <SelectItem value="manager">{t('role_manager')}</SelectItem>
                                    <SelectItem value="cashier">{t('role_cashier')}</SelectItem>
                                </SelectContent>
                            </Select>

                            <Select
                                value={filters.branch_id || 'all'}
                                onValueChange={(value) => applyFilters({ branch_id: value === 'all' ? '' : value })}
                            >
                                <SelectTrigger className="w-full sm:w-[160px]" aria-label={t('staff_branch')}>
                                    <SelectValue placeholder={t('filter_all_branches')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('filter_all_branches')}</SelectItem>
                                    {branches.map((branch) => (
                                        <SelectItem key={branch.id} value={String(branch.id)}>
                                            {branch.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select value={filters.status || 'all'} onValueChange={(value) => applyFilters({ status: value })}>
                                <SelectTrigger className="w-full sm:w-[130px]" aria-label={t('staff_status')}>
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

                {staff.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title={t('staff_empty_title')}
                        description={t('staff_empty_desc')}
                        action={
                            hasActiveFilters ? (
                                <Button variant="outline" size="sm" onClick={resetFilters}>
                                    <RotateCcw className="size-3.5" />
                                    {t('reset_filters')}
                                </Button>
                            ) : (
                                <Button size="sm" onClick={openCreateSheet}>
                                    <Plus className="size-3.5" />
                                    {t('add_staff')}
                                </Button>
                            )
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>{t('staff_name')}</TableHead>
                                    <TableHead>{t('staff_role')}</TableHead>
                                    <TableHead>{t('staff_branch')}</TableHead>
                                    <TableHead>{t('staff_status')}</TableHead>
                                    <TableHead className="text-right">{t('actions')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {staff.map((member) => (
                                    <TableRow key={member.id}>
                                        <TableCell>
                                            <div className="min-w-0">
                                                <div className="flex items-center gap-1.5">
                                                    <span className="text-foreground font-medium">{member.name}</span>
                                                    {member.is_self && (
                                                        <span className="bg-accent text-accent-foreground rounded px-1.5 py-0.5 text-[10px] font-semibold">
                                                            {t('staff_self_badge')}
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="text-muted-foreground truncate text-xs">{member.email}</p>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                label={t(roleLabelKey(member.role))}
                                                tone={member.role === 'shop_owner' ? 'success' : member.role === 'manager' ? 'info' : 'neutral'}
                                                showDot={false}
                                            />
                                        </TableCell>
                                        <TableCell className="text-muted-foreground text-xs">
                                            {member.branch_name ?? t('all_branches')}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                label={member.is_active ? t('status_active') : t('status_inactive')}
                                                tone={member.is_active ? 'success' : 'destructive'}
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="inline-flex items-center justify-end gap-1">
                                                <Button variant="ghost" size="sm" onClick={() => openEditSheet(member)}>
                                                    <Pencil className="size-3.5" />
                                                    {t('edit')}
                                                </Button>

                                                {member.is_active ? (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        disabled={!member.can_deactivate}
                                                        title={
                                                            member.is_self
                                                                ? t('cannot_deactivate_self')
                                                                : member.is_sole_active_owner
                                                                  ? t('staff_sole_owner_hint')
                                                                  : undefined
                                                        }
                                                        className="text-destructive hover:bg-destructive-subtle hover:text-destructive disabled:text-muted-foreground"
                                                        onClick={() => openStatusDialog(member, 'deactivate')}
                                                    >
                                                        <UserMinus className="size-3.5" />
                                                        {t('deactivate_staff')}
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-success hover:bg-success-subtle hover:text-success"
                                                        onClick={() => openStatusDialog(member, 'activate')}
                                                    >
                                                        <UserCheck className="size-3.5" />
                                                        {t('activate_staff')}
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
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
                        <SheetTitle className="text-base">{editingMember ? t('edit_staff') : t('add_staff')}</SheetTitle>
                        <SheetDescription className="text-xs">
                            {editingMember ? t('staff_sheet_edit_desc') : t('staff_sheet_create_desc')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submitForm} className="flex flex-1 flex-col overflow-hidden">
                        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            {editingMember?.is_sole_active_owner && (
                                <div className="bg-warning-subtle text-warning border-warning/25 flex items-start gap-2 rounded-md border px-3 py-2 text-xs">
                                    <ShieldAlert className="mt-0.5 size-4 shrink-0" />
                                    <span>{t('staff_sole_owner_hint')}</span>
                                </div>
                            )}

                            <div className="grid gap-1.5">
                                <Label htmlFor="staff_name" className="text-xs font-medium">
                                    {t('staff_name')}
                                </Label>
                                <Input
                                    id="staff_name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="staff_email" className="text-xs font-medium">
                                    {t('staff_email')}
                                </Label>
                                <Input
                                    id="staff_email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="staff_role" className="text-xs font-medium">
                                    {t('staff_role')}
                                </Label>
                                <Select
                                    value={data.role}
                                    onValueChange={(value) => {
                                        const nextRole = value as UserRole;
                                        setData('role', nextRole);
                                        if (nextRole !== 'shop_owner' && (data.branch_id === '' || data.branch_id === 'none')) {
                                            const fallbackBranch = branches.find((b) => b.is_active) ?? branches[0];
                                            if (fallbackBranch) {
                                                setData('branch_id', String(fallbackBranch.id));
                                            }
                                        }
                                    }}
                                >
                                    <SelectTrigger id="staff_role">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="shop_owner">{t('role_shop_owner')}</SelectItem>
                                        <SelectItem value="manager">{t('role_manager')}</SelectItem>
                                        <SelectItem value="cashier">{t('role_cashier')}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.role} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="staff_branch" className="text-xs font-medium">
                                    {t('staff_branch')}
                                </Label>
                                <Select value={data.branch_id || 'none'} onValueChange={(value) => setData('branch_id', value)}>
                                    <SelectTrigger id="staff_branch">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {data.role === 'shop_owner' && (
                                            <SelectItem value="none">{t('staff_branch_all_optional')}</SelectItem>
                                        )}
                                        {branches.map((branch) => (
                                            <SelectItem key={branch.id} value={String(branch.id)}>
                                                {branch.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.branch_id} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="staff_password" className="text-xs font-medium">
                                    {t('staff_password')}
                                </Label>
                                <Input
                                    id="staff_password"
                                    type="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    required={!editingMember}
                                    autoComplete="new-password"
                                    placeholder="••••••••"
                                />
                                {editingMember && <p className="text-muted-foreground text-xs">{t('staff_password_optional_hint')}</p>}
                                <InputError message={errors.password} />
                            </div>
                        </div>

                        <SheetFooter className="border-t px-5 py-3">
                            <Button type="button" variant="outline" onClick={() => setSheetOpen(false)} disabled={processing}>
                                {t('cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                {processing ? t('saving') : editingMember ? t('save_staff') : t('create_staff')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>

            <Dialog
                open={Boolean(statusDialogTarget)}
                onOpenChange={(open) => {
                    if (!open && !statusSubmitting) {
                        setStatusDialogTarget(null);
                        setStatusError(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base">
                            {statusDialogTarget?.action === 'deactivate' ? t('deactivate_staff_title') : t('activate_staff_title')}
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            {statusDialogTarget?.action === 'deactivate' ? t('deactivate_staff_desc') : t('activate_staff_desc')}
                        </DialogDescription>
                    </DialogHeader>

                    {statusDialogTarget && (
                        <div className="bg-muted/40 rounded-md border px-3 py-2.5 text-xs">
                            <p className="text-foreground font-semibold">{statusDialogTarget.member.name}</p>
                            <p className="text-muted-foreground">
                                {statusDialogTarget.member.email} · {t(roleLabelKey(statusDialogTarget.member.role))}
                            </p>
                        </div>
                    )}

                    {statusError && (
                        <div className="bg-destructive-subtle text-destructive border-destructive/20 rounded-md border px-3 py-2 text-xs font-medium">
                            {statusError}
                        </div>
                    )}

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setStatusDialogTarget(null)} disabled={statusSubmitting}>
                            {t('cancel')}
                        </Button>
                        <Button
                            type="button"
                            variant={statusDialogTarget?.action === 'deactivate' ? 'destructive' : 'default'}
                            onClick={confirmStatusChange}
                            disabled={statusSubmitting}
                        >
                            {statusSubmitting && <LoaderCircle className="size-4 animate-spin" />}
                            {statusDialogTarget?.action === 'deactivate' ? t('deactivate_staff') : t('activate_staff')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
