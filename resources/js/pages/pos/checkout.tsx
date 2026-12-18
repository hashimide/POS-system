import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/hooks/use-translations';
import AppLayout from '@/layouts/app-layout';
import {
    exceedsDiscountBps,
    formatDecimalPkr,
    formatPkr,
    multiplyMilli,
    multiplyMilliByPaisa,
    newIdempotencyKey,
    parsePkrToPaisa,
    parseQtyMilli,
} from '@/lib/pos-money';
import { type BreadcrumbItem, type CheckoutPackOption } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, Barcode, Clock, LoaderCircle, Minus, Plus, Search, ShoppingCart, Trash2 } from 'lucide-react';
import { type FormEventHandler, useEffect, useMemo, useRef, useState } from 'react';

interface OpenShiftSummary {
    id: number;
    branch_id: number;
    branch_name: string;
    branch_active: boolean;
    opened_at_display: string;
}

interface CheckoutPageProps {
    openShift: OpenShiftSummary | null;
    quickPacks: CheckoutPackOption[];
    cashierMaxDiscountBps: number;
    canOverrideCashierDiscount: boolean;
}

interface CartLine {
    pack: CheckoutPackOption;
    quantity: string;
    discount_pkr: string;
}

export default function CheckoutPage({
    openShift,
    quickPacks,
    cashierMaxDiscountBps,
    canOverrideCashierDiscount,
}: CheckoutPageProps) {
    const { t } = useTranslations();
    const scanInputRef = useRef<HTMLInputElement>(null);

    const [scanQuery, setScanQuery] = useState('');
    const [scanError, setScanError] = useState<string | null>(null);
    const [catalogPacks, setCatalogPacks] = useState<CheckoutPackOption[]>(quickPacks);
    const [searching, setSearching] = useState(false);

    const [cart, setCart] = useState<CartLine[]>([]);
    const [tenderedPkr, setTenderedPkr] = useState('0.00');
    const [idempotencyKey, setIdempotencyKey] = useState<string>(() => newIdempotencyKey());
    const [submitting, setSubmitting] = useState(false);
    const [serverErrors, setServerErrors] = useState<Record<string, string>>({});

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('dashboard', 'Dashboard'), href: '/dashboard' },
        { title: t('checkout_title', 'Checkout'), href: '/pos/checkout' },
    ];

    useEffect(() => {
        if (openShift) {
            scanInputRef.current?.focus();
        }
    }, [openShift?.id]);

    // Debounced live catalog search when typing in scan/search box
    useEffect(() => {
        if (!openShift) {
            return;
        }

        const trimmed = scanQuery.trim();

        if (trimmed === '') {
            setCatalogPacks(quickPacks);
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setSearching(true);
            try {
                const res = await fetch(`/pos/checkout/search?q=${encodeURIComponent(trimmed)}`, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });

                if (res.ok) {
                    const data = (await res.json()) as { packs: CheckoutPackOption[] };
                    setCatalogPacks(data.packs);
                }
            } catch {
                // Ignore abort
            } finally {
                setSearching(false);
            }
        }, 180);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [scanQuery, openShift?.id]);

    const rotateIdempotencyKey = () => {
        setIdempotencyKey(newIdempotencyKey());
        setServerErrors({});
    };

    const addPackToCart = (pack: CheckoutPackOption) => {
        rotateIdempotencyKey();
        setScanError(null);
        setCart((prev) => {
            const index = prev.findIndex((line) => line.pack.id === pack.id);

            if (index >= 0) {
                const currentQty = parseQtyMilli(prev[index].quantity, pack.allows_decimal);
                const nextQty = currentQty !== null ? String((currentQty + 1000) / 1000) : '1';

                return prev.map((line, i) => (i === index ? { ...line, pack, quantity: nextQty } : line));
            }

            return [...prev, { pack, quantity: '1', discount_pkr: '0.00' }];
        });
    };

    const updateLineQuantity = (index: number, quantity: string) => {
        rotateIdempotencyKey();
        setCart((prev) => prev.map((line, i) => (i === index ? { ...line, quantity } : line)));
    };

    const adjustLineStep = (index: number, delta: number) => {
        const line = cart[index];

        if (!line) {
            return;
        }

        const currentMilli = parseQtyMilli(line.quantity, line.pack.allows_decimal) ?? 1000;
        const nextMilli = currentMilli + delta * 1000;

        if (nextMilli <= 0) {
            removeLine(index);
            return;
        }

        updateLineQuantity(index, String(nextMilli / 1000));
    };

    const updateLineDiscount = (index: number, discount_pkr: string) => {
        rotateIdempotencyKey();
        setCart((prev) => prev.map((line, i) => (i === index ? { ...line, discount_pkr } : line)));
    };

    const removeLine = (index: number) => {
        rotateIdempotencyKey();
        setCart((prev) => prev.filter((_, i) => i !== index));
    };

    const clearCart = () => {
        rotateIdempotencyKey();
        setCart([]);
        setTenderedPkr('0.00');
        scanInputRef.current?.focus();
    };

    const handleBarcodeSubmit: FormEventHandler = async (event) => {
        event.preventDefault();

        const trimmed = scanQuery.trim();

        if (trimmed === '' || !openShift) {
            return;
        }

        setScanError(null);

        try {
            const res = await fetch(`/pos/checkout/barcode?barcode=${encodeURIComponent(trimmed)}`, {
                headers: { Accept: 'application/json' },
            });

            if (res.ok) {
                const data = (await res.json()) as { pack: CheckoutPackOption };
                addPackToCart(data.pack);
                setScanQuery('');
                scanInputRef.current?.focus();
                return;
            }

            if (res.status === 404) {
                setScanError(t('checkout_barcode_not_found', 'No active sellable pack matches this barcode.'));
                return;
            }

            const err = (await res.json().catch(() => null)) as { message?: string } | null;
            setScanError(err?.message ?? t('checkout_barcode_not_found', 'No active sellable pack matches this barcode.'));
        } catch {
            setScanError(t('checkout_barcode_not_found', 'No active sellable pack matches this barcode.'));
        }
    };

    // Aggregate base quantity per tracked variant across all cart lines
    const variantUsedBaseMilli = useMemo(() => {
        const map = new Map<number, number>();

        for (const line of cart) {
            if (!line.pack.track_stock) {
                continue;
            }

            const qtyMilli = parseQtyMilli(line.quantity, line.pack.allows_decimal);
            const baseMilli = parseQtyMilli(line.pack.base_quantity, true);

            if (qtyMilli === null || baseMilli === null) {
                continue;
            }

            const lineBase = multiplyMilli(qtyMilli, baseMilli);
            map.set(line.pack.variant_id, (map.get(line.pack.variant_id) ?? 0) + lineBase);
        }

        return map;
    }, [cart]);

    const cartPreview = useMemo(() => {
        let subtotalPaisa = 0;
        let totalDiscountPaisa = 0;
        let hasClientInvalidLine = false;

        const lines = cart.map((line) => {
            const qtyMilli = parseQtyMilli(line.quantity, line.pack.allows_decimal);
            const discountPaisa = parsePkrToPaisa(line.discount_pkr);
            const grossPaisa = qtyMilli !== null ? multiplyMilliByPaisa(qtyMilli, line.pack.price_paisa) : 0;
            const validDiscount = discountPaisa !== null && discountPaisa >= 0 && discountPaisa <= grossPaisa;
            const exceedsCap =
                !canOverrideCashierDiscount &&
                discountPaisa !== null &&
                exceedsDiscountBps(discountPaisa, grossPaisa, cashierMaxDiscountBps);

            let exceedsStock = false;

            if (line.pack.track_stock && line.pack.available_stock !== null) {
                const availMilli = parseQtyMilli(line.pack.available_stock, true) ?? 0;
                const usedMilli = variantUsedBaseMilli.get(line.pack.variant_id) ?? 0;
                exceedsStock = usedMilli > availMilli;
            }

            if (qtyMilli === null || !validDiscount || exceedsCap || exceedsStock) {
                hasClientInvalidLine = true;
            }

            const netPaisa = Math.max(0, grossPaisa - (discountPaisa ?? 0));
            subtotalPaisa += grossPaisa;
            totalDiscountPaisa += discountPaisa ?? 0;

            return {
                grossPaisa,
                netPaisa,
                qtyValid: qtyMilli !== null,
                discountValid: validDiscount,
                exceedsCap,
                exceedsStock,
            };
        });

        const totalPaisa = Math.max(0, subtotalPaisa - totalDiscountPaisa);
        const tenderedPaisa = parsePkrToPaisa(tenderedPkr);
        const changePaisa = tenderedPaisa !== null ? tenderedPaisa - totalPaisa : null;

        return {
            lines,
            subtotalPaisa,
            totalDiscountPaisa,
            totalPaisa,
            tenderedPaisa,
            changePaisa,
            hasClientInvalidLine,
        };
    }, [cart, tenderedPkr, variantUsedBaseMilli, canOverrideCashierDiscount, cashierMaxDiscountBps]);

    const canSubmit =
        openShift !== null &&
        openShift.branch_active &&
        cart.length > 0 &&
        !submitting &&
        !cartPreview.hasClientInvalidLine &&
        cartPreview.tenderedPaisa !== null &&
        cartPreview.tenderedPaisa >= cartPreview.totalPaisa;

    const completeSale: FormEventHandler = (event) => {
        event.preventDefault();

        if (!openShift || cart.length === 0 || submitting) {
            return;
        }

        setSubmitting(true);
        setServerErrors({});

        router.post(
            '/pos/checkout',
            {
                shift_id: openShift.id,
                idempotency_key: idempotencyKey,
                items: cart.map((line) => ({
                    variant_pack_id: line.pack.id,
                    quantity: line.quantity.trim(),
                    discount_pkr: line.discount_pkr.trim() === '' ? '0' : line.discount_pkr.trim(),
                })),
                payment: {
                    method: 'cash',
                    tendered_pkr: tenderedPkr.trim() === '' ? '0' : tenderedPkr.trim(),
                },
            },
            {
                preserveScroll: true,
                onError: (errors) => {
                    setServerErrors(errors);
                },
                onFinish: () => {
                    setSubmitting(false);
                },
            },
        );
    };

    const discountCapPercent = (cashierMaxDiscountBps / 100).toFixed(2);

    return (
        <AppLayout breadcrumbs={breadcrumbs} fullWidth>
            <Head title={t('checkout_title', 'Checkout')} />

            <div className="space-y-4">
                <PageHeader
                    title={t('checkout_title', 'Checkout')}
                    description={t('checkout_description', 'Scan barcode or search packs, apply allowed discounts, and complete cash sales.')}
                    badge={
                        openShift ? (
                            <StatusBadge
                                label={`${openShift.branch_name} · ${t('status_open', 'Open')} #${openShift.id}`}
                                tone="success"
                            />
                        ) : (
                            <StatusBadge label={t('dashboard_shift_closed', 'No Open Shift')} tone="warning" />
                        )
                    }
                    actions={
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/pos/shifts">
                                <Clock className="mr-1.5 size-4" />
                                {t('nav_shifts', 'Shifts')}
                            </Link>
                        </Button>
                    }
                />

                {!openShift || !openShift.branch_active ? (
                    <Card className="p-8">
                        <EmptyState
                            icon={Clock}
                            title={t('checkout_open_shift_required', 'You need an open shift to make sales.')}
                            description={t('no_open_shift_banner', 'No open shift. Open a shift before taking sales at checkout.')}
                            action={
                                <Button asChild>
                                    <Link href="/pos/shifts">{t('checkout_open_shift_cta', 'Open a shift')}</Link>
                                </Button>
                            }
                        />
                    </Card>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-12">
                        {/* Left column: Barcode scan + search + quick-pick packs */}
                        <div className="space-y-4 lg:col-span-7">
                            <Card className="p-4">
                                <form onSubmit={handleBarcodeSubmit} className="space-y-2">
                                    <Label htmlFor="checkout-barcode-input" className="flex items-center gap-1.5 text-xs font-medium">
                                        <Barcode className="size-3.5" />
                                        {t('checkout_scan_label', 'Barcode scan or item search')}
                                    </Label>
                                    <div className="flex gap-2">
                                        <div className="relative flex-1">
                                            <Search className="text-muted-foreground pointer-events-none absolute top-2.5 left-3 size-4" />
                                            <Input
                                                ref={scanInputRef}
                                                id="checkout-barcode-input"
                                                value={scanQuery}
                                                onChange={(e) => {
                                                    setScanQuery(e.target.value);
                                                    setScanError(null);
                                                }}
                                                placeholder={t(
                                                    'checkout_scan_placeholder',
                                                    'Scan barcode and press Enter, or search name/code...',
                                                )}
                                                className="h-9 pl-9 font-mono text-sm"
                                                autoComplete="off"
                                            />
                                        </div>
                                        <Button type="submit" variant="secondary" className="h-9">
                                            {t('search', 'Search')}
                                        </Button>
                                    </div>
                                    <InputError message={scanError ?? undefined} />
                                </form>
                            </Card>

                            <Card className="p-4">
                                <div className="mb-3 flex items-center justify-between">
                                    <h2 className="text-sm font-semibold">{t('checkout_quick_items', 'Quick items')}</h2>
                                    {searching && <span className="text-muted-foreground text-xs">{t('loading', 'Loading...')}</span>}
                                </div>

                                {catalogPacks.length === 0 ? (
                                    <EmptyState
                                        icon={Search}
                                        title={t('no_results', 'No matching records found.')}
                                        description={t('products_empty_desc', 'Create a product or clear your search and filters.')}
                                    />
                                ) : (
                                    <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
                                        {catalogPacks.map((pack) => {
                                            const stockOut =
                                                pack.track_stock &&
                                                pack.available_stock !== null &&
                                                (parseQtyMilli(pack.available_stock, true) ?? 0) <= 0;

                                            return (
                                                <button
                                                    key={pack.id}
                                                    type="button"
                                                    disabled={stockOut}
                                                    onClick={() => addPackToCart(pack)}
                                                    className="bg-background hover:border-primary/60 hover:bg-accent/40 flex flex-col justify-between rounded-lg border p-3 text-left transition-colors disabled:opacity-50"
                                                >
                                                    <div className="space-y-0.5">
                                                        <div className="flex items-start justify-between gap-2">
                                                            <span className="text-foreground line-clamp-1 text-sm font-medium">
                                                                {pack.product_name}
                                                            </span>
                                                            <span className="text-primary shrink-0 text-sm font-semibold tabular-nums">
                                                                {pack.price_formatted}
                                                            </span>
                                                        </div>
                                                        <p className="text-muted-foreground text-xs">
                                                            {pack.variant_name} · {pack.pack_name} ({pack.base_quantity_display} {pack.unit_code})
                                                        </p>
                                                    </div>

                                                    <div className="mt-2 flex items-center justify-between gap-2 text-[11px]">
                                                        <span className="text-muted-foreground font-mono">
                                                            {pack.barcode ?? pack.product_code}
                                                        </span>
                                                        <span className={stockOut ? 'text-destructive font-medium' : 'text-muted-foreground tabular-nums'}>
                                                            {pack.track_stock
                                                                ? `${t('checkout_available_stock', 'Available')}: ${pack.available_stock_display ?? '0'}`
                                                                : t('checkout_untracked_stock', 'Untracked')}
                                                        </span>
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                            </Card>
                        </div>

                        {/* Right column: Cart + Discounts + Tendered + Complete Sale */}
                        <div className="lg:col-span-5">
                            <Card className="p-4">
                                <form onSubmit={completeSale} className="space-y-4">
                                    <div className="flex items-center justify-between border-b pb-3">
                                        <div className="flex items-center gap-2">
                                            <ShoppingCart className="size-4" />
                                            <h2 className="text-sm font-semibold">{t('checkout_cart_title', 'Current Cart')}</h2>
                                        </div>
                                        {cart.length > 0 && (
                                            <Button type="button" variant="ghost" size="sm" className="h-7 text-xs" onClick={clearCart}>
                                                {t('checkout_clear_cart', 'Clear cart')}
                                            </Button>
                                        )}
                                    </div>

                                    {!canOverrideCashierDiscount && (
                                        <p className="text-muted-foreground text-xs">
                                            {t('checkout_discount_cap_notice', 'Cashier max discount limit:')}{' '}
                                            <span className="font-semibold tabular-nums">{discountCapPercent}%</span>
                                        </p>
                                    )}

                                    {(serverErrors.items || serverErrors.shift_id || serverErrors.idempotency_key || serverErrors.branch_id) && (
                                        <div className="bg-destructive-subtle text-destructive flex items-start gap-2 rounded-md border border-destructive/20 p-3 text-xs">
                                            <AlertCircle className="mt-0.5 size-4 shrink-0" />
                                            <span>
                                                {serverErrors.items ??
                                                    serverErrors.shift_id ??
                                                    serverErrors.idempotency_key ??
                                                    serverErrors.branch_id}
                                            </span>
                                        </div>
                                    )}

                                    {cart.length === 0 ? (
                                        <EmptyState
                                            icon={ShoppingCart}
                                            title={t('checkout_cart_empty_title', 'Cart is empty')}
                                            description={t(
                                                'checkout_cart_empty_desc',
                                                'Scan a barcode or pick an item from the catalog list to start a sale.',
                                            )}
                                        />
                                    ) : (
                                        <div className="divide-y rounded-md border">
                                            {cart.map((line, index) => {
                                                const preview = cartPreview.lines[index];
                                                const lineQtyError = serverErrors[`items.${index}.quantity`];
                                                const lineDiscountError = serverErrors[`items.${index}.discount_pkr`];
                                                const linePackError = serverErrors[`items.${index}.variant_pack_id`];

                                                return (
                                                    <div key={line.pack.id} className="space-y-2 p-3">
                                                        <div className="flex items-start justify-between gap-2">
                                                            <div className="min-w-0">
                                                                <p className="truncate text-sm font-medium">{line.pack.product_name}</p>
                                                                <p className="text-muted-foreground text-xs">
                                                                    {line.pack.variant_name} · {line.pack.pack_name} ·{' '}
                                                                    <span className="tabular-nums">{line.pack.price_formatted}</span>
                                                                </p>
                                                            </div>
                                                            <div className="flex items-center gap-2">
                                                                <span className="text-sm font-semibold tabular-nums">
                                                                    {formatPkr(preview?.netPaisa ?? 0)}
                                                                </span>
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    className="text-muted-foreground hover:text-destructive size-7 p-0"
                                                                    aria-label={t('remove_line', 'Remove line')}
                                                                    onClick={() => removeLine(index)}
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </Button>
                                                            </div>
                                                        </div>

                                                        <div className="grid grid-cols-2 gap-2">
                                                            <div className="space-y-1">
                                                                <Label htmlFor={`cart-qty-${index}`} className="text-xs">
                                                                    {t('quantity', 'Quantity')}
                                                                </Label>
                                                                <div className="flex items-center gap-1">
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        className="h-8 w-8 p-0"
                                                                        onClick={() => adjustLineStep(index, -1)}
                                                                        aria-label="Decrease quantity"
                                                                    >
                                                                        <Minus className="size-3.5" />
                                                                    </Button>
                                                                    <Input
                                                                        id={`cart-qty-${index}`}
                                                                        value={line.quantity}
                                                                        onChange={(e) => updateLineQuantity(index, e.target.value)}
                                                                        inputMode="decimal"
                                                                        className="h-8 text-center tabular-nums"
                                                                    />
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        className="h-8 w-8 p-0"
                                                                        onClick={() => adjustLineStep(index, 1)}
                                                                        aria-label="Increase quantity"
                                                                    >
                                                                        <Plus className="size-3.5" />
                                                                    </Button>
                                                                </div>
                                                            </div>

                                                            <div className="space-y-1">
                                                                <Label htmlFor={`cart-discount-${index}`} className="text-xs">
                                                                    {t('checkout_discount_pkr', 'Discount (PKR)')}
                                                                </Label>
                                                                <Input
                                                                    id={`cart-discount-${index}`}
                                                                    value={line.discount_pkr}
                                                                    onChange={(e) => updateLineDiscount(index, e.target.value)}
                                                                    inputMode="decimal"
                                                                    placeholder="0.00"
                                                                    className="h-8 tabular-nums"
                                                                />
                                                            </div>
                                                        </div>

                                                        {(lineQtyError ||
                                                            lineDiscountError ||
                                                            linePackError ||
                                                            preview?.exceedsStock ||
                                                            preview?.exceedsCap ||
                                                            !preview?.qtyValid ||
                                                            !preview?.discountValid) && (
                                                            <div className="space-y-0.5 text-xs">
                                                                <InputError message={linePackError ?? lineQtyError} />
                                                                <InputError message={lineDiscountError} />
                                                                {preview?.exceedsStock && (
                                                                    <p className="text-destructive">
                                                                        {t('checkout_insufficient_stock_hint', 'Exceeds available branch stock')} (
                                                                        {line.pack.available_stock_display ?? '0'} {line.pack.unit_code})
                                                                    </p>
                                                                )}
                                                                {preview?.exceedsCap && (
                                                                    <p className="text-destructive">
                                                                        {t('checkout_discount_exceeds_cap_hint', 'Exceeds cashier limit')} (
                                                                        {discountCapPercent}%)
                                                                    </p>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}

                                    <div className="bg-muted/40 space-y-2 rounded-lg border p-3 text-sm">
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">{t('checkout_subtotal', 'Subtotal')}</span>
                                            <span className="font-medium tabular-nums">{formatPkr(cartPreview.subtotalPaisa)}</span>
                                        </div>
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">{t('checkout_total_discount', 'Total discount')}</span>
                                            <span className="font-medium tabular-nums">-{formatPkr(cartPreview.totalDiscountPaisa)}</span>
                                        </div>
                                        <div className="flex items-center justify-between border-t pt-2 text-base font-semibold">
                                            <span>{t('checkout_total_payable', 'Total payable')}</span>
                                            <span className="tabular-nums">{formatPkr(cartPreview.totalPaisa)}</span>
                                        </div>
                                    </div>

                                    <div className="space-y-2">
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="checkout-tendered">{t('checkout_tendered_pkr', 'Cash tendered (PKR)')}</Label>
                                            <Button
                                                type="button"
                                                variant="link"
                                                size="sm"
                                                className="h-auto p-0 text-xs"
                                                disabled={cart.length === 0}
                                                onClick={() => {
                                                    rotateIdempotencyKey();
                                                    setTenderedPkr(formatDecimalPkr(cartPreview.totalPaisa));
                                                }}
                                            >
                                                {t('checkout_exact_cash', 'Exact cash')}
                                            </Button>
                                        </div>
                                        <Input
                                            id="checkout-tendered"
                                            value={tenderedPkr}
                                            onChange={(e) => {
                                                rotateIdempotencyKey();
                                                setTenderedPkr(e.target.value);
                                            }}
                                            inputMode="decimal"
                                            placeholder="0.00"
                                            className="h-10 text-base font-semibold tabular-nums"
                                        />
                                        <InputError message={serverErrors['payment.tendered_pkr'] ?? serverErrors['payment.method']} />

                                        <div className="flex items-center justify-between text-sm">
                                            <span className="text-muted-foreground">{t('checkout_change_due', 'Change due')}</span>
                                            <span
                                                className={`font-semibold tabular-nums ${
                                                    cartPreview.changePaisa !== null && cartPreview.changePaisa < 0
                                                        ? 'text-destructive'
                                                        : 'text-success'
                                                }`}
                                            >
                                                {cartPreview.changePaisa !== null ? formatPkr(Math.max(0, cartPreview.changePaisa)) : '—'}
                                            </span>
                                        </div>

                                        {cart.length > 0 && cartPreview.tenderedPaisa !== null && cartPreview.tenderedPaisa < cartPreview.totalPaisa && (
                                            <p className="text-destructive text-xs">
                                                {t('checkout_tendered_short_hint', 'Tendered cash is less than total payable.')}
                                            </p>
                                        )}
                                    </div>

                                    <Button type="submit" className="h-10 w-full" disabled={!canSubmit}>
                                        {submitting && <LoaderCircle className="mr-2 size-4 animate-spin" />}
                                        {submitting
                                            ? t('checkout_completing', 'Completing...')
                                            : t('checkout_complete_sale', 'Complete sale')}
                                    </Button>
                                </form>
                            </Card>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
