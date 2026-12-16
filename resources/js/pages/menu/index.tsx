import { Link, router } from '@inertiajs/react';
import { BookOpen, Plus, Search } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney } from '@/lib/format';
import { index, update } from '@/routes/menu';
import { edit as editRecipe } from '@/routes/menu/recipe';
import { create as createProduct } from '@/routes/products';
import type { IdName, Option, Paginated } from '@/types';

type MenuRow = {
    id: number;
    name: string;
    category: string | null;
    price: string;
    cost: string;
    show_on_menu: boolean;
    track_stock: boolean;
    kitchen_station: string | null;
    ingredients_count: number;
    modifier_groups: string[];
};

export default function MenuIndex({
    products,
    categories,
    stations,
    filters: initialFilters,
}: {
    products: Paginated<MenuRow>;
    categories: IdName[];
    stations: Option[];
    filters: { search: string; category: number | null; show: string };
}) {
    const { filters, update: setFilter } = useFilters(
        index.url(),
        initialFilters,
    );

    function save(
        product: MenuRow,
        changes: Partial<
            Pick<MenuRow, 'show_on_menu' | 'track_stock' | 'kitchen_station'>
        >,
    ) {
        router.patch(update.url(product.id), changes, {
            preserveScroll: true,
            preserveState: true,
        });
    }

    return (
        <>
            <PageHeader
                title="Menu & recipes"
                description="What can be ordered, where it is prepared and what it is made of. Changes save right away."
                actions={
                    <Link
                        href={createProduct.url()}
                        className={buttonClasses()}
                    >
                        <Plus />
                        New product
                    </Link>
                }
            />
            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            aria-label="Search products"
                            placeholder="Search products"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                setFilter('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        aria-label="Category"
                        className="md:w-48"
                        value={filters.category ?? ''}
                        onChange={(e) =>
                            setFilter(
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
                        aria-label="Show"
                        className="md:w-48"
                        value={filters.show}
                        onChange={(e) => setFilter('show', e.target.value)}
                    >
                        <option value="all">All products</option>
                        <option value="menu">On the menu</option>
                        <option value="hidden">Not on the menu</option>
                    </Select>
                </div>
                {products.data.length === 0 ? (
                    <EmptyState icon={BookOpen} title="No products found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Product</TH>
                                <TH className="text-right">Price</TH>
                                <TH className="text-right">Cost</TH>
                                <TH>On menu</TH>
                                <TH>Prepared at</TH>
                                <TH>Stock</TH>
                                <TH>Modifiers</TH>
                                <TH />
                            </tr>
                        </THead>
                        <TBody>
                            {products.data.map((product) => (
                                <TR key={product.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {product.name}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {product.category ??
                                                'Uncategorized'}
                                        </p>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(product.price)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(product.cost)}
                                    </TD>
                                    <TD>
                                        <input
                                            type="checkbox"
                                            aria-label={`Show ${product.name} on the menu`}
                                            className="size-4 accent-primary"
                                            checked={product.show_on_menu}
                                            onChange={(e) =>
                                                save(product, {
                                                    show_on_menu:
                                                        e.target.checked,
                                                })
                                            }
                                        />
                                    </TD>
                                    <TD>
                                        <Select
                                            aria-label={`Where ${product.name} is prepared`}
                                            className="h-9 w-40"
                                            disabled={!product.show_on_menu}
                                            value={
                                                product.kitchen_station ?? ''
                                            }
                                            onChange={(e) =>
                                                save(product, {
                                                    kitchen_station:
                                                        e.target.value || null,
                                                })
                                            }
                                        >
                                            <option value="">No ticket</option>
                                            {stations.map((station) => (
                                                <option
                                                    key={station.value}
                                                    value={station.value}
                                                >
                                                    {station.label}
                                                </option>
                                            ))}
                                        </Select>
                                    </TD>
                                    <TD>
                                        {product.ingredients_count > 0 ? (
                                            <span className="whitespace-nowrap">
                                                {product.ingredients_count}{' '}
                                                ingredient
                                                {product.ingredients_count === 1
                                                    ? ''
                                                    : 's'}
                                            </span>
                                        ) : (
                                            <Select
                                                aria-label={`Stock of ${product.name}`}
                                                className="h-9 w-36"
                                                value={
                                                    product.track_stock
                                                        ? '1'
                                                        : '0'
                                                }
                                                onChange={(e) =>
                                                    save(product, {
                                                        track_stock:
                                                            e.target.value ===
                                                            '1',
                                                    })
                                                }
                                            >
                                                <option value="1">
                                                    Counted
                                                </option>
                                                <option value="0">
                                                    Not counted
                                                </option>
                                            </Select>
                                        )}
                                    </TD>
                                    <TD className="text-slate-500">
                                        {product.modifier_groups.join(', ') ||
                                            '—'}
                                    </TD>
                                    <TD className="text-right">
                                        <Link
                                            href={editRecipe.url(product.id)}
                                            className={buttonClasses(
                                                'outline',
                                                'sm',
                                            )}
                                        >
                                            Recipe & modifiers
                                        </Link>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={products} />
            </Card>
        </>
    );
}
