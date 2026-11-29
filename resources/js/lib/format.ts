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
