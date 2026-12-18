/**
 * Float-free client-side PKR and 3-decimal quantity helpers for POS checkout previews.
 * Server-side CompleteSale remains sole authority.
 */

export function parsePkrToPaisa(value: string): number | null {
    const trimmed = value.trim();

    if (trimmed === '') {
        return 0;
    }

    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(trimmed);

    if (!match) {
        return null;
    }

    const whole = Number.parseInt(match[1], 10);
    const frac = Number.parseInt((match[2] ?? '').padEnd(2, '0'), 10);

    if (!Number.isSafeInteger(whole) || !Number.isSafeInteger(frac)) {
        return null;
    }

    const paisa = whole * 100 + frac;

    return Number.isSafeInteger(paisa) ? paisa : null;
}

export function parseQtyMilli(value: string, allowsDecimal: boolean): number | null {
    const trimmed = value.trim();
    const match = /^(\d+)(?:\.(\d{1,3}))?$/.exec(trimmed);

    if (!match) {
        return null;
    }

    const whole = Number.parseInt(match[1], 10);
    const fracStr = (match[2] ?? '').padEnd(3, '0');
    const frac = Number.parseInt(fracStr, 10);

    if (!allowsDecimal && frac !== 0) {
        return null;
    }

    const milli = whole * 1000 + frac;

    if (!Number.isSafeInteger(milli) || milli <= 0) {
        return null;
    }

    return milli;
}

export function multiplyMilliByPaisa(qtyMilli: number, unitPricePaisa: number): number {
    const product = (BigInt(qtyMilli) * BigInt(unitPricePaisa) + 500n) / 1000n;

    return Number(product);
}

export function multiplyMilli(leftMilli: number, rightMilli: number): number {
    const product = (BigInt(leftMilli) * BigInt(rightMilli) + 500n) / 1000n;

    return Number(product);
}

export function exceedsDiscountBps(discountPaisa: number, grossPaisa: number, maxDiscountBps: number): boolean {
    if (discountPaisa < 0 || grossPaisa < 0) {
        return true;
    }

    return BigInt(discountPaisa) * 10000n > BigInt(grossPaisa) * BigInt(maxDiscountBps);
}

export function formatPkr(paisa: number): string {
    const negative = paisa < 0;
    const abs = Math.abs(Math.trunc(paisa));
    const whole = Math.floor(abs / 100);
    const frac = String(abs % 100).padStart(2, '0');
    const formattedWhole = whole.toLocaleString('en-US');

    return `${negative ? '-' : ''}Rs ${formattedWhole}.${frac}`;
}

export function formatDecimalPkr(paisa: number): string {
    const negative = paisa < 0;
    const abs = Math.abs(Math.trunc(paisa));
    const whole = Math.floor(abs / 100);
    const frac = String(abs % 100).padStart(2, '0');

    return `${negative ? '-' : ''}${whole}.${frac}`;
}

export function newIdempotencyKey(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `pos-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}
