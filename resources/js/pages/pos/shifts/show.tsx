import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { CashMovementSheet, CloseShiftSheet } from '@/components/pos/shift-action-sheets';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type ShiftDetail } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowLeftRight, Lock } from 'lucide-react';
import { useState } from 'react';

export default function ShiftShow({ shift }: { shift: ShiftDetail }) {
    const { t } = useTranslations();
    const [movementOpen, setMovementOpen] = useState(false);
    const [closeOpen, setCloseOpen] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('shifts_title', 'Shifts'), href: '/pos/shifts' },
        { title: `#${shift.id}`, href: `/pos/shifts/${shift.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('shift_detail_title', 'Shift details')} #${shift.id}`} />

            <div className="space-y-4">
                <PageHeader
                    title={`${t('shift_detail_title', 'Shift details')} #${shift.id}`}
                    description={`${shift.branch_name} · ${shift.cashier_name}`}
                    badge={
                        <StatusBadge
                            label={shift.status === 'open' ? t('status_open', 'Open') : t('status_closed', 'Closed')}
                            tone={shift.status === 'open' ? 'success' : 'neutral'}
                        />
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/pos/shifts">
                                    <ArrowLeft className="mr-1.5 size-4" />
                                    {t('back_to_shifts', 'Back to shifts')}
                                </Link>
                            </Button>
                            {shift.can_manage && (
                                <>
                                    <Button variant="outline" size="sm" onClick={() => setMovementOpen(true)}>
                                        <ArrowLeftRight className="mr-1.5 size-4" />
                                        {t('record_cash_movement', 'Cash in / out')}
                                    </Button>
                                    <Button variant="destructive" size="sm" onClick={() => setCloseOpen(true)}>
                                        <Lock className="mr-1.5 size-4" />
                                        {t('close_shift', 'Close shift')}
                                    </Button>
                                </>
                            )}
                        </div>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="p-4">
                        <p className="text-muted-foreground text-xs">{t('opening_cash', 'Opening cash')}</p>
                        <p className="mt-1 text-lg font-semibold tabular-nums">{shift.opening_cash_formatted}</p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-muted-foreground text-xs">{t('cash_sales', 'Cash sales')}</p>
                        <p className="mt-1 text-lg font-semibold tabular-nums">{shift.cash_sales_formatted}</p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-muted-foreground text-xs">
                            {t('cash_in', 'Cash in')} / {t('cash_out', 'Cash out')}
                        </p>
                        <p className="mt-1 text-sm font-semibold tabular-nums">
                            <span className="text-success">+{shift.cash_in_formatted}</span>
                            <span className="text-muted-foreground mx-1.5">/</span>
                            <span className="text-warning">-{shift.cash_out_formatted}</span>
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-muted-foreground text-xs">{t('expected_cash', 'Expected cash')}</p>
                        <p className="mt-1 text-lg font-semibold tabular-nums">{shift.expected_cash_formatted}</p>
                    </Card>
                </div>

                <Card className="p-4">
                    <div className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <p className="text-muted-foreground text-xs">{t('branch', 'Branch')}</p>
                            <p className="font-medium">{shift.branch_name}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs">{t('cashier', 'Cashier')}</p>
                            <p className="font-medium">{shift.cashier_name}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs">{t('opened_at', 'Opened at')}</p>
                            <p className="font-medium tabular-nums">{shift.opened_at_display}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs">{t('closed_at', 'Closed at')}</p>
                            <p className="font-medium tabular-nums">{shift.closed_at_display ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs">{t('closed_by', 'Closed by')}</p>
                            <p className="font-medium">{shift.closed_by_name ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs">
                                {t('counted_cash', 'Counted cash')} / {t('cash_variance', 'Variance')}
                            </p>
                            <p className="font-medium tabular-nums">
                                {shift.counted_cash_formatted ?? '—'}
                                {shift.variance_formatted ? ` (${shift.variance_formatted})` : ''}
                            </p>
                        </div>
                        {shift.note && (
                            <div className="sm:col-span-2 lg:col-span-3">
                                <p className="text-muted-foreground text-xs">{t('shift_note', 'Note (optional)')}</p>
                                <p className="mt-0.5">{shift.note}</p>
                            </div>
                        )}
                    </div>
                </Card>

                <Card className="overflow-hidden">
                    <div className="border-b px-4 py-3">
                        <h2 className="text-sm font-semibold">{t('cash_movements_title', 'Drawer Cash Movements')}</h2>
                    </div>

                    {shift.cash_movements.length === 0 ? (
                        <div className="p-6">
                            <EmptyState
                                icon={ArrowLeftRight}
                                title={t('cash_movements_title', 'Drawer Cash Movements')}
                                description={t('cash_movements_empty', 'No mid-shift cash movements recorded for this shift.')}
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('sold_at', 'Date & time')}</TableHead>
                                        <TableHead>{t('cash_movement_direction', 'Direction')}</TableHead>
                                        <TableHead className="text-right">{t('cash_movement_amount_pkr', 'Amount (PKR)')}</TableHead>
                                        <TableHead>{t('cash_movement_reason', 'Reason')}</TableHead>
                                        <TableHead>{t('recorded_by', 'Recorded by')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {shift.cash_movements.map((movement) => (
                                        <TableRow key={movement.id}>
                                            <TableCell className="text-muted-foreground tabular-nums">{movement.created_at_display}</TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    label={movement.direction === 'in' ? t('cash_in', 'Cash in') : t('cash_out', 'Cash out')}
                                                    tone={movement.direction === 'in' ? 'success' : 'warning'}
                                                />
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{movement.amount_formatted}</TableCell>
                                            <TableCell>{movement.reason}</TableCell>
                                            <TableCell>{movement.user_name}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </Card>
            </div>

            <CashMovementSheet shift={shift} open={movementOpen} onOpenChange={setMovementOpen} />
            <CloseShiftSheet shift={shift} open={closeOpen} onOpenChange={setCloseOpen} />
        </AppLayout>
    );
}
