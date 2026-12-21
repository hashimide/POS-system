import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { PaginationBar } from '@/components/pagination-bar';
import { CashMovementSheet, CloseShiftSheet } from '@/components/pos/shift-action-sheets';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PaginatedData, type PosBranchOption, type SharedData, type ShiftRow } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeftRight, Clock, Eye, LoaderCircle, Lock, Plus, ShoppingCart } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface ShiftsIndexProps {
    shifts: PaginatedData<ShiftRow>;
    openShift: ShiftRow | null;
    branches: PosBranchOption[];
    filterBranches: PosBranchOption[];
    filters: {
        branch_id: string;
        status: string;
    };
}

export default function ShiftsIndex({ shifts, openShift, branches, filterBranches, filters }: ShiftsIndexProps) {
    const { t } = useTranslations();
    const { capabilities } = usePage<SharedData>().props;
    const [openSheetVisible, setOpenSheetVisible] = useState(false);
    const [movementShift, setMovementShift] = useState<ShiftRow | null>(null);
    const [closingShift, setClosingShift] = useState<ShiftRow | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('shifts_title', 'Shifts'), href: '/pos/shifts' },
    ];

    const openForm = useForm({
        branch_id: String(branches[0]?.id ?? ''),
        opening_cash_pkr: '0.00',
        note: '',
    });

    const openCreateSheet = () => {
        openForm.clearErrors();
        openForm.setData({
            branch_id: String(branches[0]?.id ?? ''),
            opening_cash_pkr: '0.00',
            note: '',
        });
        setOpenSheetVisible(true);
    };

    const submitOpenShift: FormEventHandler = (event) => {
        event.preventDefault();
        openForm.post('/pos/shifts', {
            preserveScroll: true,
            onSuccess: () => setOpenSheetVisible(false),
        });
    };

    const applyFilter = (next: Partial<ShiftsIndexProps['filters']>) => {
        router.get('/pos/shifts', { ...filters, ...next }, { preserveState: true, replace: true });
    };

    const hasFilters = filters.branch_id !== '' || filters.status !== '';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('shifts_title', 'Shifts')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('shifts_title', 'Shifts')}
                    description={t('shifts_description', 'Open and close cashier shifts, record drawer cash movements, and reconcile expected cash.')}
                    actions={
                        openShift ? (
                            <div className="flex flex-wrap items-center gap-2">
                                {capabilities?.canSell && (
                                    <Button asChild size="sm">
                                        <Link href="/pos/checkout">
                                            <ShoppingCart className="mr-1.5 size-4" />
                                            {t('go_to_checkout', 'Go to checkout')}
                                        </Link>
                                    </Button>
                                )}
                                {openShift.can_manage && (
                                    <>
                                        <Button variant="outline" size="sm" onClick={() => setMovementShift(openShift)}>
                                            <ArrowLeftRight className="mr-1.5 size-4" />
                                            {t('record_cash_movement', 'Cash in / out')}
                                        </Button>
                                        <Button variant="destructive" size="sm" onClick={() => setClosingShift(openShift)}>
                                            <Lock className="mr-1.5 size-4" />
                                            {t('close_shift', 'Close shift')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        ) : (
                            <Button size="sm" onClick={openCreateSheet} disabled={branches.length === 0}>
                                <Plus className="mr-1.5 size-4" />
                                {t('open_shift', 'Open shift')}
                            </Button>
                        )
                    }
                />

                {openShift ? (
                    <Card className="p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b pb-3">
                            <div className="flex items-center gap-2">
                                <span className="text-sm font-semibold">
                                    {t('current_open_shift', 'Your open shift')} #{openShift.id}
                                </span>
                                <StatusBadge label={t('status_open', 'Open')} tone="success" />
                                <span className="text-muted-foreground text-xs">
                                    {openShift.branch_name} · <span className="tabular-nums">{openShift.opened_at_display}</span>
                                </span>
                            </div>
                            <Button variant="ghost" size="sm" asChild className="h-8">
                                <Link href={`/pos/shifts/${openShift.id}`}>
                                    <Eye className="mr-1.5 size-3.5" />
                                    {t('view_details', 'View details')}
                                </Link>
                            </Button>
                        </div>

                        <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            <div>
                                <p className="text-muted-foreground text-xs">{t('opening_cash', 'Opening cash')}</p>
                                <p className="text-sm font-semibold tabular-nums">{openShift.opening_cash_formatted}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">{t('cash_sales', 'Cash sales')}</p>
                                <p className="text-sm font-semibold tabular-nums">{openShift.cash_sales_formatted}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">{t('cash_in', 'Cash in')}</p>
                                <p className="text-success text-sm font-semibold tabular-nums">{openShift.cash_in_formatted}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">{t('cash_out', 'Cash out')}</p>
                                <p className="text-warning text-sm font-semibold tabular-nums">{openShift.cash_out_formatted}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">{t('expected_cash', 'Expected cash')}</p>
                                <p className="text-foreground text-base font-semibold tabular-nums">{openShift.expected_cash_formatted}</p>
                            </div>
                        </div>
                    </Card>
                ) : (
                    <div className="bg-warning-subtle/60 border-warning/25 flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm">
                        <span className="text-foreground">{t('no_open_shift_banner', 'No open shift. Open a shift before taking sales at checkout.')}</span>
                        <Button size="sm" onClick={openCreateSheet} disabled={branches.length === 0}>
                            <Plus className="mr-1.5 size-4" />
                            {t('open_shift', 'Open shift')}
                        </Button>
                    </div>
                )}

                <Card className="overflow-hidden">
                    <div className="flex flex-wrap items-center gap-2 border-b p-3">
                        {filterBranches.length > 1 && (
                            <Select value={filters.branch_id || 'all'} onValueChange={(value) => applyFilter({ branch_id: value === 'all' ? '' : value })}>
                                <SelectTrigger className="h-9 w-[190px]" aria-label={t('branch', 'Branch')}>
                                    <SelectValue placeholder={t('all_branches', 'All branches')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('all_branches', 'All branches')}</SelectItem>
                                    {filterBranches.map((branch) => (
                                        <SelectItem key={branch.id} value={String(branch.id)}>
                                            {branch.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}

                        <Select value={filters.status || 'all'} onValueChange={(value) => applyFilter({ status: value === 'all' ? '' : value })}>
                            <SelectTrigger className="h-9 w-[160px]" aria-label={t('branch_status', 'Status')}>
                                <SelectValue placeholder={t('all_statuses', 'All statuses')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('all_statuses', 'All statuses')}</SelectItem>
                                <SelectItem value="open">{t('status_open', 'Open')}</SelectItem>
                                <SelectItem value="closed">{t('status_closed', 'Closed')}</SelectItem>
                            </SelectContent>
                        </Select>

                        {hasFilters && (
                            <Button variant="ghost" size="sm" onClick={() => applyFilter({ branch_id: '', status: '' })}>
                                {t('reset_filters', 'Reset filters')}
                            </Button>
                        )}
                    </div>

                    {shifts.data.length === 0 ? (
                        <div className="p-6">
                            <EmptyState
                                icon={Clock}
                                title={t('shifts_empty_title', 'No shifts found')}
                                description={t('shifts_empty_desc', 'Open a shift to start selling or clear your active filters.')}
                                action={
                                    hasFilters ? (
                                        <Button variant="outline" size="sm" onClick={() => applyFilter({ branch_id: '', status: '' })}>
                                            {t('reset_filters', 'Reset filters')}
                                        </Button>
                                    ) : undefined
                                }
                            />
                        </div>
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('branch', 'Branch')}</TableHead>
                                            <TableHead>{t('cashier', 'Cashier')}</TableHead>
                                            <TableHead>{t('opened_at', 'Opened at')}</TableHead>
                                            <TableHead>{t('branch_status', 'Status')}</TableHead>
                                            <TableHead className="text-right">{t('opening_cash', 'Opening cash')}</TableHead>
                                            <TableHead className="text-right">{t('cash_sales', 'Cash sales')}</TableHead>
                                            <TableHead className="text-right">{t('expected_cash', 'Expected cash')}</TableHead>
                                            <TableHead className="text-right">{t('counted_cash', 'Counted cash')}</TableHead>
                                            <TableHead className="text-right">{t('cash_variance', 'Variance')}</TableHead>
                                            <TableHead className="text-right">{t('actions', 'Actions')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {shifts.data.map((shift) => (
                                            <TableRow key={shift.id}>
                                                <TableCell className="font-medium">{shift.branch_name}</TableCell>
                                                <TableCell>{shift.cashier_name}</TableCell>
                                                <TableCell className="text-muted-foreground tabular-nums">{shift.opened_at_display}</TableCell>
                                                <TableCell>
                                                    <StatusBadge
                                                        label={shift.status === 'open' ? t('status_open', 'Open') : t('status_closed', 'Closed')}
                                                        tone={shift.status === 'open' ? 'success' : 'neutral'}
                                                    />
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">{shift.opening_cash_formatted}</TableCell>
                                                <TableCell className="text-right tabular-nums">{shift.cash_sales_formatted}</TableCell>
                                                <TableCell className="text-right font-medium tabular-nums">{shift.expected_cash_formatted}</TableCell>
                                                <TableCell className="text-right tabular-nums">{shift.counted_cash_formatted ?? '—'}</TableCell>
                                                <TableCell
                                                    className={`text-right tabular-nums ${
                                                        shift.variance_paisa !== null && shift.variance_paisa < 0
                                                            ? 'text-destructive font-medium'
                                                            : shift.variance_paisa !== null && shift.variance_paisa > 0
                                                              ? 'text-info font-medium'
                                                              : ''
                                                    }`}
                                                >
                                                    {shift.variance_formatted ?? '—'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1">
                                                        <Button variant="ghost" size="sm" asChild className="h-8 px-2">
                                                            <Link href={`/pos/shifts/${shift.id}`}>{t('view_details', 'View details')}</Link>
                                                        </Button>
                                                        {shift.can_manage && (
                                                            <>
                                                                <Button
                                                                    variant="outline"
                                                                    size="sm"
                                                                    className="h-8 px-2"
                                                                    onClick={() => setMovementShift(shift)}
                                                                >
                                                                    {t('record_cash_movement', 'Cash in / out')}
                                                                </Button>
                                                                <Button
                                                                    variant="destructive"
                                                                    size="sm"
                                                                    className="h-8 px-2"
                                                                    onClick={() => setClosingShift(shift)}
                                                                >
                                                                    {t('close_shift', 'Close shift')}
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                            <PaginationBar paginated={shifts} />
                        </>
                    )}
                </Card>
            </div>

            <Sheet open={openSheetVisible} onOpenChange={setOpenSheetVisible}>
                <SheetContent className="flex w-full flex-col sm:max-w-[440px]">
                    <SheetHeader>
                        <SheetTitle>{t('open_shift', 'Open shift')}</SheetTitle>
                        <SheetDescription>
                            {t('shift_open_sheet_desc', 'Enter the opening cash float counted in the drawer to start your shift.')}
                        </SheetDescription>
                    </SheetHeader>

                    <form onSubmit={submitOpenShift} className="flex flex-1 flex-col justify-between gap-4 overflow-y-auto py-4">
                        <div className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="open-shift-branch">{t('branch', 'Branch')}</Label>
                                {branches.length > 1 ? (
                                    <Select value={openForm.data.branch_id} onValueChange={(value) => openForm.setData('branch_id', value)}>
                                        <SelectTrigger id="open-shift-branch" className="h-9">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {branches.map((branch) => (
                                                <SelectItem key={branch.id} value={String(branch.id)}>
                                                    {branch.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                ) : (
                                    <Input id="open-shift-branch" value={branches[0]?.name ?? ''} readOnly className="bg-muted/50 h-9" />
                                )}
                                <InputError message={openForm.errors.branch_id} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="open-shift-cash">{t('opening_cash_pkr', 'Opening cash (PKR)')}</Label>
                                <Input
                                    id="open-shift-cash"
                                    value={openForm.data.opening_cash_pkr}
                                    onChange={(e) => openForm.setData('opening_cash_pkr', e.target.value)}
                                    inputMode="decimal"
                                    placeholder="0.00"
                                    className="h-9 tabular-nums"
                                    required
                                />
                                <InputError message={openForm.errors.opening_cash_pkr || (openForm.errors as Record<string, string>).shift} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="open-shift-note">{t('shift_note', 'Note (optional)')}</Label>
                                <Textarea
                                    id="open-shift-note"
                                    value={openForm.data.note}
                                    onChange={(e) => openForm.setData('note', e.target.value)}
                                    rows={3}
                                />
                                <InputError message={openForm.errors.note} />
                            </div>
                        </div>

                        <SheetFooter className="border-t pt-4">
                            <Button type="button" variant="outline" onClick={() => setOpenSheetVisible(false)} disabled={openForm.processing}>
                                {t('cancel', 'Cancel')}
                            </Button>
                            <Button type="submit" disabled={openForm.processing}>
                                {openForm.processing && <LoaderCircle className="mr-2 size-4 animate-spin" />}
                                {openForm.processing ? t('saving', 'Saving...') : t('open_shift', 'Open shift')}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>

            <CashMovementSheet shift={movementShift} open={movementShift !== null} onOpenChange={(open) => !open && setMovementShift(null)} />
            <CloseShiftSheet shift={closingShift} open={closingShift !== null} onOpenChange={(open) => !open && setClosingShift(null)} />
        </AppLayout>
    );
}
