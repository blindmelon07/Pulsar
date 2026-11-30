import { formatMoney, formatQuantity } from '@/lib/format';

export type ValueType = 'text' | 'money' | 'number' | 'percent' | 'date';

/**
 * Formats a report cell by its column type. Empty values show as an em dash.
 */
export function formatValue(
    value: string | number | null | undefined,
    type: ValueType,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    switch (type) {
        case 'money':
            return formatMoney(value);
        case 'number':
            return formatQuantity(value);
        case 'percent':
            return `${Number(value).toFixed(1)}%`;
        default:
            return String(value);
    }
}

/**
 * Short axis labels: ₱1.2k, ₱3.4M, 85%.
 */
export function formatCompact(value: number, type: ValueType): string {
    if (type === 'percent') {
        return `${Math.round(value)}%`;
    }

    const compact = new Intl.NumberFormat('en-PH', {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(value);

    return type === 'money' ? `₱${compact}` : compact;
}

export function isNumericType(type: ValueType): boolean {
    return type === 'money' || type === 'number' || type === 'percent';
}
