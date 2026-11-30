export type Option = { value: string; label: string };

export type IdName = { id: number; name: string };

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

/** Laravel LengthAwarePaginator serialized to JSON. */
export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    per_page: number;
};

export type Unit = { id: number; name: string; abbreviation: string };

export type ProductUnit = {
    id?: number;
    unit_id: number | '';
    conversion_factor: string;
    price: string;
    barcode: string | null;
};

export type Product = {
    id: number;
    sku: string;
    barcode: string | null;
    name: string;
    description: string | null;
    category_id: number | null;
    unit_id: number;
    cost: string;
    price: string;
    reorder_level: string;
    is_active: boolean;
    units: ProductUnit[];
};

export type Customer = {
    id: number;
    code: string;
    name: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    area_id: number | null;
    tin: string | null;
    payment_terms_days: number;
    credit_limit: string;
    latitude: string | null;
    longitude: string | null;
    notes: string | null;
    is_active: boolean;
};

export type Supplier = {
    id: number;
    code: string;
    name: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    tin: string | null;
    payment_terms_days: number;
    notes: string | null;
    is_active: boolean;
};

export type WarehouseType = 'main' | 'branch' | 'van';

export type Warehouse = {
    id: number;
    code: string;
    name: string;
    type: WarehouseType;
    vehicle_id: number | null;
    address: string | null;
    is_active: boolean;
};

export type Toast = { type: 'success' | 'error'; message: string };
