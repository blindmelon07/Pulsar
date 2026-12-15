import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Building2, Package, Truck, Wallet, Warehouse } from 'lucide-react';
import type { DashboardAlert } from '@/components/dashboard-alerts';
import { DashboardAlerts } from '@/components/dashboard-alerts';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { SetupStep } from '@/components/setup-checklist';
import { SetupChecklist } from '@/components/setup-checklist';
import { Badge } from '@/components/ui/badge';
import { Card, CardHeader } from '@/components/ui/card';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import { edit as productEdit } from '@/routes/products';
import { index as stockIndex } from '@/routes/stock';
import { index as movementsIndex } from '@/routes/stock-movements';

type Stats = {
    products: number;
    customers: number;
    suppliers: number;
    warehouses: number;
    stockValue: number;
};

type LowStockItem = {
    id: number;
    sku: string;
    name: string;
    on_hand: number;
    reorder_level: number;
};

type RecentMovement = {
    id: number;
    type: string;
    quantity: string;
    product: string;
    warehouse: string;
    user: string | null;
    created_at: string | null;
};

function StatCard({
    label,
    value,
    icon: Icon,
}: {
    label: string;
    value: string;
    icon: LucideIcon;
}) {
    return (
        <Card className="flex items-center gap-4 p-5">
            <div className="rounded-lg bg-primary-soft p-2.5 text-primary">
                <Icon className="size-5" />
            </div>
            <div>
                <p className="text-sm text-slate-500">{label}</p>
                <p className="text-xl font-semibold text-slate-900 tabular-nums">
                    {value}
                </p>
            </div>
        </Card>
    );
}

function ListSkeleton() {
    return (
        <div className="animate-pulse space-y-3 p-5">
            {Array.from({ length: 5 }).map((_, index) => (
                <div key={index} className="h-4 rounded bg-slate-100" />
            ))}
        </div>
    );
}

export default function Dashboard({
    stats,
    setup,
    alerts,
    lowStock,
    recentMovements,
}: {
    stats: Stats;
    setup: SetupStep[] | null;
    alerts?: DashboardAlert[];
    lowStock?: LowStockItem[];
    recentMovements?: RecentMovement[];
}) {
    const { auth } = usePage().props;

    return (
        <>
            <PageHeader
                title="Dashboard"
                description={`Welcome back, ${auth.user?.name ?? ''}.`}
            />

            {setup && <SetupChecklist steps={setup} />}

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <StatCard
                    label="Active products"
                    value={stats.products.toLocaleString()}
                    icon={Package}
                />
                <StatCard
                    label="Customers"
                    value={stats.customers.toLocaleString()}
                    icon={Building2}
                />
                <StatCard
                    label="Suppliers"
                    value={stats.suppliers.toLocaleString()}
                    icon={Truck}
                />
                <StatCard
                    label="Warehouses"
                    value={stats.warehouses.toLocaleString()}
                    icon={Warehouse}
                />
                <StatCard
                    label="Stock value (cost)"
                    value={formatMoney(stats.stockValue)}
                    icon={Wallet}
                />
            </div>

            <DashboardAlerts alerts={alerts} />

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader
                        title="Low stock"
                        description="Total on hand at or below the reorder level"
                        actions={
                            <Link
                                href={stockIndex.url({ query: { low: 1 } })}
                                className="text-sm font-medium text-primary hover:underline"
                            >
                                View all
                            </Link>
                        }
                    />
                    {!lowStock ? (
                        <ListSkeleton />
                    ) : lowStock.length === 0 ? (
                        <EmptyState
                            title="All stocked up"
                            description="No product is below its reorder level."
                        />
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {lowStock.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-4 px-5 py-3"
                                >
                                    <div className="min-w-0">
                                        <Link
                                            href={productEdit.url(item.id)}
                                            className="block truncate text-sm font-medium text-slate-800 hover:text-primary"
                                        >
                                            {item.name}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {item.sku}
                                        </p>
                                    </div>
                                    <div className="text-right text-sm tabular-nums">
                                        <Badge
                                            tone={
                                                item.on_hand <= 0
                                                    ? 'red'
                                                    : 'amber'
                                            }
                                        >
                                            {formatQuantity(item.on_hand)} on
                                            hand
                                        </Badge>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            reorder at{' '}
                                            {formatQuantity(item.reorder_level)}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card>
                    <CardHeader
                        title="Recent stock movements"
                        actions={
                            <Link
                                href={movementsIndex.url()}
                                className="text-sm font-medium text-primary hover:underline"
                            >
                                View ledger
                            </Link>
                        }
                    />
                    {!recentMovements ? (
                        <ListSkeleton />
                    ) : recentMovements.length === 0 ? (
                        <EmptyState title="No movements yet" />
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {recentMovements.map((movement) => {
                                const quantity = Number(movement.quantity);

                                return (
                                    <li
                                        key={movement.id}
                                        className="flex items-center justify-between gap-4 px-5 py-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-slate-800">
                                                {movement.product}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {movement.type} ·{' '}
                                                {movement.warehouse} ·{' '}
                                                {formatDateTime(
                                                    movement.created_at,
                                                )}
                                            </p>
                                        </div>
                                        <span
                                            className={
                                                quantity < 0
                                                    ? 'font-medium text-red-600 tabular-nums'
                                                    : 'font-medium text-emerald-600 tabular-nums'
                                            }
                                        >
                                            {quantity > 0 ? '+' : ''}
                                            {formatQuantity(quantity)}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Card>
            </div>
        </>
    );
}
