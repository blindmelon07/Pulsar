import type {
    CartAdjustments,
    CartLine,
    DiscountTypeValue,
    LookupProduct,
} from '@/types/sales';

/**
 * Browser preview of App\Services\CartPricing. All math is in centavos.
 * The server recomputes everything on save; keep the two in step.
 */

export function toCents(value: string | number | null | undefined): number {
    return Math.round(Number(value || 0) * 100);
}

export function fromCents(cents: number): number {
    return cents / 100;
}

export function discountAmount(
    type: DiscountTypeValue | '',
    value: string,
    base: number,
): number {
    const cents = Math.max(0, toCents(value));
    let amount = 0;

    if (type === 'flat') {
        amount = cents;
    } else if (type === 'percent') {
        amount = Math.round((base * Math.min(cents, 10000)) / 10000);
    }

    return Math.min(Math.max(amount, 0), Math.max(base, 0));
}

export function unitPriceCents(
    product: LookupProduct,
    productUnitId: number | null,
): number {
    const unit = product.units.find((option) => option.id === productUnitId);

    return toCents(unit ? unit.price : product.price);
}

export function unitLabel(
    product: LookupProduct,
    productUnitId: number | null,
): string {
    return (
        product.units.find((option) => option.id === productUnitId)?.unit ??
        product.unit
    );
}

export function conversionFactor(
    product: LookupProduct,
    productUnitId: number | null,
): number {
    return (
        product.units.find((option) => option.id === productUnitId)
            ?.conversion_factor ?? 1
    );
}

export type PricedLine = {
    unitPrice: number;
    gross: number;
    discount: number;
    total: number;
};

export function priceLine(line: CartLine): PricedLine {
    const unitPrice = unitPriceCents(line.product, line.product_unit_id);
    const quantity = Math.round(Number(line.quantity || 0) * 1000) / 1000;
    const gross = Math.round(unitPrice * quantity);
    const discount = discountAmount(
        line.discount_type,
        line.discount_value,
        gross,
    );

    return { unitPrice, gross, discount, total: gross - discount };
}

export type PricedCart = {
    lines: PricedLine[];
    subtotal: number;
    lineDiscounts: number;
    orderDiscount: number;
    discountTotal: number;
    deliveryFee: number;
    surcharge: number;
    total: number;
    withholding: number;
    amountDue: number;
    discountPercent: number;
};

export function priceCart(
    lines: CartLine[],
    adjustments: CartAdjustments,
): PricedCart {
    const priced = lines.map(priceLine);
    const subtotal = priced.reduce((sum, line) => sum + line.gross, 0);
    const lineDiscounts = priced.reduce((sum, line) => sum + line.discount, 0);
    const orderDiscount = discountAmount(
        adjustments.order_discount_type,
        adjustments.order_discount_value,
        subtotal - lineDiscounts,
    );
    const deliveryFee = toCents(adjustments.delivery_fee);
    const surcharge = toCents(adjustments.surcharge);
    const total =
        subtotal - lineDiscounts - orderDiscount + deliveryFee + surcharge;
    const withholding = toCents(adjustments.withholding_tax);
    const discountTotal = lineDiscounts + orderDiscount;

    return {
        lines: priced,
        subtotal,
        lineDiscounts,
        orderDiscount,
        discountTotal,
        deliveryFee,
        surcharge,
        total,
        withholding,
        amountDue: total - withholding,
        discountPercent: subtotal > 0 ? (discountTotal / subtotal) * 100 : 0,
    };
}

/** Shape the server expects for cart items. */
export function cartItemsPayload(lines: CartLine[]) {
    return lines.map((line) => ({
        product_id: line.product.id,
        product_unit_id: line.product_unit_id,
        quantity: line.quantity,
        discount_type: line.discount_type || null,
        discount_value: line.discount_type ? line.discount_value || '0' : null,
    }));
}

let lineCounter = 0;

export function newCartLine(
    product: LookupProduct,
    productUnitId: number | null = null,
): CartLine {
    lineCounter += 1;

    return {
        key: `${product.id}-${Date.now()}-${lineCounter}`,
        product,
        product_unit_id: productUnitId,
        quantity: '1',
        discount_type: '',
        discount_value: '',
    };
}
