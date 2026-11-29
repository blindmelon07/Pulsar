import { Link } from '@inertiajs/react';
import { Plus, Truck, Warehouse as WarehouseIcon } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { formatQuantity } from '@/lib/format';
import { index as stockIndex } from '@/routes/stock';
import { create, edit } from '@/routes/warehouses';
import type { WarehouseType } from '@/types';

type WarehouseRow = {
    id: number;
    code: string;
    name: string;
    type: WarehouseType;
    type_label: string;
    address: string | null;
    is_active: boolean;
    products_count: number;
    total_quantity: number;
};

const typeTones: Record<WarehouseType, BadgeTone> = {
    main: 'violet',
    branch: 'blue',
    van: 'amber',
};

export default function WarehousesIndex({
    warehouses,
}: {
    warehouses: WarehouseRow[];
}) {
    return (
        <>
            <PageHeader
                title="Warehouses"
                description="Stock locations. A van is a mobile warehouse, so stock on the road is always known."
                actions={
                    <Link href={create.url()} className={buttonClasses()}>
                        <Plus />
                        New warehouse
                    </Link>
                }
            />

            {warehouses.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={WarehouseIcon}
                        title="No warehouses yet"
                        description="Create your main warehouse first."
                    />
                </Card>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {warehouses.map((warehouse) => {
                        const Icon =
                            warehouse.type === 'van' ? Truck : WarehouseIcon;

                        return (
                            <Card
                                key={warehouse.id}
                                className="flex flex-col p-5"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="flex items-center gap-3">
                                        <div className="rounded-lg bg-slate-100 p-2.5 text-slate-600">
                                            <Icon className="size-5" />
                                        </div>
                                        <div>
                                            <Link
                                                href={edit.url(warehouse.id)}
                                                className="font-semibold text-slate-900 hover:text-primary"
                                            >
                                                {warehouse.name}
                                            </Link>
                                            <p className="text-xs text-slate-500">
                                                {warehouse.code}
                                            </p>
                                        </div>
                                    </div>
                                    <Badge tone={typeTones[warehouse.type]}>
                                        {warehouse.type_label}
                                    </Badge>
                                </div>
                                {warehouse.address && (
                                    <p className="mt-3 line-clamp-2 text-sm text-slate-500">
                                        {warehouse.address}
                                    </p>
                                )}
                                <div className="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-sm">
                                    <div>
                                        <p className="text-slate-500">
                                            Products in stock
                                        </p>
                                        <p className="font-semibold tabular-nums">
                                            {warehouse.products_count}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-slate-500">
                                            Total units
                                        </p>
                                        <p className="font-semibold tabular-nums">
                                            {formatQuantity(
                                                warehouse.total_quantity,
                                            )}
                                        </p>
                                    </div>
                                </div>
                                <div className="mt-4 flex items-center justify-between">
                                    <StatusBadge active={warehouse.is_active} />
                                    <Link
                                        href={stockIndex.url({
                                            query: { warehouse: warehouse.id },
                                        })}
                                        className="text-sm font-medium text-primary hover:underline"
                                    >
                                        View stock
                                    </Link>
                                </div>
                            </Card>
                        );
                    })}
                </div>
            )}
        </>
    );
}
