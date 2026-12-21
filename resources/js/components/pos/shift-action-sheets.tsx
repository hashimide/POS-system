import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { useTranslations } from '@/hooks/use-translations';
import { formatDecimalPkr } from '@/lib/pos-money';
import { type CashMovementDirection, type ShiftRow } from '@/types';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useEffect } from 'react';

interface CashMovementSheetProps {
    shift: ShiftRow | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export function CashMovementSheet({ shift, open, onOpenChange }: CashMovementSheetProps) {
    const { t } = useTranslations();

    const { data, setData, post, processing, errors, clearErrors, reset } = useForm<{
        direction: CashMovementDirection;
        amount_pkr: string;
        reason: string;
    }>({
        direction: 'in',
        amount_pkr: '',
        reason: '',
    });

    useEffect(() => {
        if (open) {
            clearErrors();
            reset();
        }
    }, [open, shift?.id]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (!shift) {
            return;
        }

        post(`/pos/shifts/${shift.id}/cash-movements`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="flex w-full flex-col sm:max-w-[440px]">
                <SheetHeader>
                    <SheetTitle>{t('record_cash_movement', 'Cash in / out')}</SheetTitle>
                    <SheetDescription>
                        {t('shift_cash_movement_desc', 'Record a mid-shift cash-in or cash-out drawer adjustment with a clear reason.')}
                    </SheetDescription>
                </SheetHeader>

                <form onSubmit={submit} className="flex flex-1 flex-col justify-between gap-4 overflow-y-auto py-4">
                    <div className="space-y-4">
                        {shift && (
                            <div className="bg-muted/50 rounded-md border px-3 py-2 text-xs">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">{t('branch', 'Branch')}</span>
                                    <span className="font-medium">{shift.branch_name}</span>
                                </div>
                                <div className="mt-1 flex items-center justify-between">
                                    <span className="text-muted-foreground">{t('expected_cash', 'Expected cash')}</span>
                                    <span className="font-semibold tabular-nums">{shift.expected_cash_formatted}</span>
                                </div>
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="cash-movement-direction">{t('cash_movement_direction', 'Direction')}</Label>
                            <Select value={data.direction} onValueChange={(value) => setData('direction', value as CashMovementDirection)}>
                                <SelectTrigger id="cash-movement-direction" className="h-9">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="in">{t('cash_in', 'Cash in')}</SelectItem>
                                    <SelectItem value="out">{t('cash_out', 'Cash out')}</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={errors.direction} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="cash-movement-amount">{t('cash_movement_amount_pkr', 'Amount (PKR)')}</Label>
                            <Input
                                id="cash-movement-amount"
                                value={data.amount_pkr}
                                onChange={(e) => setData('amount_pkr', e.target.value)}
                                inputMode="decimal"
                                placeholder="500.00"
                                className="h-9 tabular-nums"
                                required
                            />
                            <InputError message={errors.amount_pkr} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="cash-movement-reason">{t('cash_movement_reason', 'Reason')}</Label>
                            <Textarea
                                id="cash-movement-reason"
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                                rows={3}
                                required
                            />
                            <InputError message={errors.reason || (errors as Record<string, string>).shift} />
                        </div>
                    </div>

                    <SheetFooter className="border-t pt-4">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={processing}>
                            {t('cancel', 'Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="mr-2 size-4 animate-spin" />}
                            {processing ? t('saving', 'Saving...') : t('save', 'Save')}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}

interface CloseShiftSheetProps {
    shift: ShiftRow | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export function CloseShiftSheet({ shift, open, onOpenChange }: CloseShiftSheetProps) {
    const { t } = useTranslations();

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        counted_cash_pkr: '',
        note: '',
    });

    useEffect(() => {
        if (open && shift) {
            clearErrors();
            setData({
                counted_cash_pkr: formatDecimalPkr(Math.max(0, shift.expected_cash_paisa)),
                note: shift.note ?? '',
            });
        }
    }, [open, shift?.id]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (!shift) {
            return;
        }

        post(`/pos/shifts/${shift.id}/close`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="flex w-full flex-col sm:max-w-[440px]">
                <SheetHeader>
                    <SheetTitle>{t('close_shift', 'Close shift')}</SheetTitle>
                    <SheetDescription>
                        {t('shift_close_sheet_desc', 'Count the cash in the drawer and confirm closing. Closed shifts cannot be reopened.')}
                    </SheetDescription>
                </SheetHeader>

                <form onSubmit={submit} className="flex flex-1 flex-col justify-between gap-4 overflow-y-auto py-4">
                    <div className="space-y-4">
                        {shift && (
                            <div className="bg-muted/50 space-y-1.5 rounded-md border p-3 text-xs">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">{t('opening_cash', 'Opening cash')}</span>
                                    <span className="font-medium tabular-nums">{shift.opening_cash_formatted}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">{t('cash_sales', 'Cash sales')}</span>
                                    <span className="font-medium tabular-nums">{shift.cash_sales_formatted}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">{t('cash_in', 'Cash in')}</span>
                                    <span className="font-medium tabular-nums">{shift.cash_in_formatted}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">{t('cash_out', 'Cash out')}</span>
                                    <span className="font-medium tabular-nums">{shift.cash_out_formatted}</span>
                                </div>
                                <div className="flex items-center justify-between border-t pt-1.5">
                                    <span className="text-foreground font-semibold">{t('expected_cash', 'Expected cash')}</span>
                                    <span className="text-foreground font-semibold tabular-nums">{shift.expected_cash_formatted}</span>
                                </div>
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="close-shift-counted">{t('counted_cash_pkr', 'Counted cash (PKR)')}</Label>
                            <Input
                                id="close-shift-counted"
                                value={data.counted_cash_pkr}
                                onChange={(e) => setData('counted_cash_pkr', e.target.value)}
                                inputMode="decimal"
                                placeholder="0.00"
                                className="h-9 tabular-nums"
                                required
                            />
                            <InputError message={errors.counted_cash_pkr || (errors as Record<string, string>).shift} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="close-shift-note">{t('shift_note', 'Note (optional)')}</Label>
                            <Textarea id="close-shift-note" value={data.note} onChange={(e) => setData('note', e.target.value)} rows={3} />
                            <InputError message={errors.note} />
                        </div>
                    </div>

                    <SheetFooter className="border-t pt-4">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={processing}>
                            {t('cancel', 'Cancel')}
                        </Button>
                        <Button type="submit" variant="destructive" disabled={processing}>
                            {processing && <LoaderCircle className="mr-2 size-4 animate-spin" />}
                            {processing ? t('saving', 'Saving...') : t('close_shift', 'Close shift')}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
