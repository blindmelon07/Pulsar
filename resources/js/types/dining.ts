export type OrderItem = {
    id: number;
    name: string;
    /** Set only when sold in another unit than the product's base unit. */
    unit_name: string | null;
    quantity: number;
    unit_price: string;
    total: string;
    modifiers: string[];
    notes: string | null;
    status: 'new' | 'sent' | 'preparing' | 'ready' | 'served' | 'cancelled';
    status_label: string;
    round: number | null;
    paid: boolean;
    cancel_reason: string | null;
};

export type DiningOrder = {
    id: number;
    number: string;
    title: string;
    type: 'dine_in' | 'tab' | 'takeout';
    type_label: string;
    status: 'open' | 'paid' | 'cancelled';
    status_label: string;
    table_id: number | null;
    name: string | null;
    guests: number | null;
    server: string;
    opened_at: string;
    cancel_reason: string | null;
    service_charge_percent: number;
    subtotal: string;
    service_charge: string;
    total: string;
    items: OrderItem[];
    sales: {
        id: number;
        number: string;
        amount_due: string;
        voided: boolean;
    }[];
};

export type MenuItem = {
    id: number;
    name: string;
    category: string | null;
    price: string;
    unit: string;
    units: { id: number; unit: string; price: string }[];
    modifier_groups: {
        id: number;
        name: string;
        min_select: number;
        max_select: number;
        options: { id: number; name: string; price: string }[];
    }[];
};
