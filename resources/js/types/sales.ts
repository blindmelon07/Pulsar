export type DiscountTypeValue = 'flat' | 'percent';

export type LookupUnit = {
    id: number;
    unit: string;
    conversion_factor: number;
    price: string;
};

/** A product as returned by the lookup.products endpoint. */
export type LookupProduct = {
    id: number;
    sku: string;
    barcode?: string | null;
    name: string;
    price: string;
    unit: string;
    on_hand?: number | null;
    exact_match?: boolean;
    matched_unit_id?: number | null;
    units: LookupUnit[];
};

export type LookupCustomer = {
    id: number;
    code: string;
    name: string;
    phone?: string | null;
    payment_terms_days: number;
    credit_limit: string;
    balance?: string;
};

export type CartLine = {
    key: string;
    product: LookupProduct;
    product_unit_id: number | null;
    quantity: string;
    discount_type: DiscountTypeValue | '';
    discount_value: string;
};

export type CartAdjustments = {
    order_discount_type: DiscountTypeValue | '';
    order_discount_value: string;
    delivery_fee: string;
    surcharge?: string;
    withholding_tax?: string;
};

export type CompletedSale = {
    id: number;
    number: string;
    total: string;
    change: string;
    balance: string;
};
