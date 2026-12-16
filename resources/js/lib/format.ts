const money = new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
});

const quantity = new Intl.NumberFormat('en-PH', {
    maximumFractionDigits: 3,
});

const dateTime = new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export function formatMoney(value: string | number | null | undefined): string {
    return money.format(Number(value ?? 0));
}

export function formatQuantity(
    value: string | number | null | undefined,
): string {
    return quantity.format(Number(value ?? 0));
}

export function formatDateTime(value: string | null | undefined): string {
    return value ? dateTime.format(new Date(value)) : '';
}

/** Time since a moment, e.g. "12 min" or "1 h 05 min". */
export function elapsed(since: string): string {
    const minutes = Math.max(
        0,
        Math.floor((Date.now() - new Date(since).getTime()) / 60_000),
    );

    return minutes < 60
        ? `${minutes} min`
        : `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')} min`;
}
