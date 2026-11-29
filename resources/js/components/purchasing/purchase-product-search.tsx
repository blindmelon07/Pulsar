import { useHttp } from '@inertiajs/react';
import { Loader2, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { purchaseProducts } from '@/routes/lookup';

export type PurchaseProduct = {
    id: number;
    sku: string;
    name: string;
    cost: string;
    unit: string;
    units: { id: number; unit: string; conversion_factor: number }[];
    last_costs: {
        product_unit_id: number | null;
        unit_cost: string;
        last_purchased_on: string;
    }[];
};

/**
 * Product search for purchase orders. Shows the product cost and, when a supplier is chosen, their last price.
 */
export function PurchaseProductSearch({
    supplierId,
    onPick,
}: {
    supplierId: number | '';
    onPick: (product: PurchaseProduct) => void;
}) {
    const http = useHttp<Record<string, never>, PurchaseProduct[]>({});
    const [search, setSearch] = useState('');
    const [results, setResults] = useState<PurchaseProduct[]>([]);
    const [open, setOpen] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        return () => {
            if (timer.current) {
                clearTimeout(timer.current);
            }
        };
    }, []);

    function onChange(value: string) {
        setSearch(value);

        if (timer.current) {
            clearTimeout(timer.current);
        }

        if (value.trim().length < 2) {
            setResults([]);
            setOpen(false);

            return;
        }

        timer.current = setTimeout(() => {
            const query: Record<string, string | number> = {
                search: value.trim(),
            };

            if (supplierId) {
                query.supplier = supplierId;
            }

            void http.get(purchaseProducts.url({ query })).then((found) => {
                setResults(found);
                setOpen(true);
            });
        }, 250);
    }

    function pick(product: PurchaseProduct) {
        onPick(product);
        setSearch('');
        setResults([]);
        setOpen(false);
    }

    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <Input
                value={search}
                onChange={(e) => onChange(e.target.value)}
                onBlur={() => setTimeout(() => setOpen(false), 150)}
                placeholder="Search products to order by name or SKU"
                className="pl-9"
                aria-label="Search products to order"
                autoComplete="off"
            />
            {http.processing && (
                <Loader2 className="absolute top-1/2 right-3 size-4 -translate-y-1/2 animate-spin text-slate-400" />
            )}
            {open && (
                <ul className="absolute z-30 mt-1 max-h-80 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                    {results.length === 0 && (
                        <li className="px-4 py-3 text-sm text-slate-500">
                            No products match “{search}”.
                        </li>
                    )}
                    {results.map((product) => {
                        const lastBase = product.last_costs.find(
                            (price) => price.product_unit_id === null,
                        );

                        return (
                            <li key={product.id}>
                                <button
                                    type="button"
                                    onMouseDown={(e) => {
                                        e.preventDefault();
                                        pick(product);
                                    }}
                                    className="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left hover:bg-slate-50"
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm font-medium text-slate-900">
                                            {product.name}
                                        </span>
                                        <span className="text-xs text-slate-500">
                                            {product.sku}
                                        </span>
                                    </span>
                                    <span className="text-right text-xs text-slate-500">
                                        Cost {formatMoney(product.cost)}/
                                        {product.unit}
                                        {lastBase && (
                                            <span className="block text-primary">
                                                Supplier last{' '}
                                                {formatMoney(
                                                    lastBase.unit_cost,
                                                )}{' '}
                                                ({lastBase.last_purchased_on})
                                            </span>
                                        )}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
