import { Link } from '@inertiajs/react';
import { Package, Plus, Search, Upload } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useCan } from '@/hooks/use-can';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney, formatQuantity } from '@/lib/format';
import { show as importPage } from '@/routes/imports';
import { create, edit, index } from '@/routes/products';
import type { IdName, Paginated } from '@/types';

type ProductRow = {
    id: number;
    sku: string;
    barcode: string | null;
    name: string;
    category: string | null;
    unit: string;
    cost: string;
    price: string;
    on_hand: number;
    reorder_level: number;
    is_active: boolean;
};

type Filters = {
    search: string;
    category: number | null;
    status: string;
};

export default function ProductsIndex({
    products,
    categories,
    filters: initialFilters,
}: {
    products: Paginated<ProductRow>;
    categories: IdName[];
    filters: Filters;
}) {
    const can = useCan();
    const canManage = can('products.manage');
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Products"
                description="Your catalog, prices and total stock across warehouses."
                actions={
                    canManage && (
                        <div className="flex gap-2">
                            <Link
                                href={importPage.url('products')}
                                className={buttonClasses('secondary')}
                            >
                                <Upload />
                                Import CSV
                            </Link>
                            <Link
                                href={create.url()}
                                className={buttonClasses()}
                            >
                                <Plus />
                                New product
                            </Link>
                        </div>
                    )
                }
            />

            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Search name, SKU or barcode"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        className="md:w-52"
                        value={filters.category ?? ''}
                        onChange={(e) =>
                            update(
                                'category',
                                e.target.value ? Number(e.target.value) : null,
                            )
                        }
                    >
                        <option value="">All categories</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </Select>
                    <Select
                        className="md:w-40"
                        value={filters.status}
                        onChange={(e) => update('status', e.target.value)}
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="all">All</option>
                    </Select>
                </div>

                {products.data.length === 0 ? (
                    <EmptyState
                        icon={Package}
                        title="No products found"
                        description="Try a different search, or add your first product."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Product</TH>
                                <TH>Category</TH>
                                <TH className="text-right">Cost</TH>
                                <TH className="text-right">Price</TH>
                                <TH className="text-right">On hand</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {products.data.map((product) => {
                                const isLow =
                                    product.reorder_level > 0 &&
                                    product.on_hand <= product.reorder_level;

                                return (
                                    <TR key={product.id}>
                                        <TD>
                                            {canManage ? (
                                                <Link
                                                    href={edit.url(product.id)}
                                                    className="font-medium text-slate-900 hover:text-primary"
                                                >
                                                    {product.name}
                                                </Link>
                                            ) : (
                                                <span className="font-medium text-slate-900">
                                                    {product.name}
                                                </span>
                                            )}
                                            <p className="text-xs text-slate-500">
                                                {product.sku}
                                                {product.barcode &&
                                                    ` · ${product.barcode}`}
                                            </p>
                                        </TD>
                                        <TD>{product.category ?? '—'}</TD>
                                        <TD className="text-right tabular-nums">
                                            {formatMoney(product.cost)}
                                        </TD>
                                        <TD className="text-right font-medium tabular-nums">
                                            {formatMoney(product.price)}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {isLow ? (
                                                <Badge
                                                    tone={
                                                        product.on_hand <= 0
                                                            ? 'red'
                                                            : 'amber'
                                                    }
                                                >
                                                    {formatQuantity(
                                                        product.on_hand,
                                                    )}{' '}
                                                    {product.unit}
                                                </Badge>
                                            ) : (
                                                `${formatQuantity(product.on_hand)} ${product.unit}`
                                            )}
                                        </TD>
                                        <TD>
                                            <StatusBadge
                                                active={product.is_active}
                                            />
                                        </TD>
                                    </TR>
                                );
                            })}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={products} />
            </Card>
        </>
    );
}
