import { Link, useForm } from '@inertiajs/react';
import { ClipboardCheck, Play } from 'lucide-react';
import type { FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime } from '@/lib/format';
import { show, store } from '@/routes/stock-counts';
import type { IdName, Paginated } from '@/types';

type CountRow = {
    id: number;
    number: string;
    warehouse: string;
    items_count: number;
    status: string;
    status_label: string;
    user: string;
    reviewer: string | null;
    created_at: string | null;
};

const tones: Record<string, BadgeTone> = {
    counting: 'blue',
    submitted: 'amber',
    approved: 'green',
    rejected: 'red',
};

export default function StockCountsIndex({
    counts,
    warehouses,
}: {
    counts: Paginated<CountRow>;
    warehouses: IdName[];
}) {
    const { data, setData, post, processing, errors } = useForm({
        warehouse_id: warehouses[0]?.id ?? '',
        notes: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url());
    }

    return (
        <>
            <PageHeader
                title="Cycle counts"
                description="Count what is physically on the shelf. Variances post to stock only after approval."
            />
            <Card className="mb-6">
                <CardBody>
                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-3 sm:flex-row sm:items-start"
                    >
                        <div className="sm:w-64">
                            <Select
                                value={data.warehouse_id}
                                onChange={(e) =>
                                    setData(
                                        'warehouse_id',
                                        Number(e.target.value),
                                    )
                                }
                                aria-label="Warehouse"
                            >
                                {warehouses.map((warehouse) => (
                                    <option
                                        key={warehouse.id}
                                        value={warehouse.id}
                                    >
                                        {warehouse.name}
                                    </option>
                                ))}
                            </Select>
                            {errors.warehouse_id && (
                                <p className="mt-1 text-xs text-red-600">
                                    {errors.warehouse_id}
                                </p>
                            )}
                        </div>
                        <Input
                            placeholder="Notes, e.g. Aisle 3 or month-end count"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                        />
                        <Button type="submit" disabled={processing}>
                            <Play />
                            Start count
                        </Button>
                    </form>
                    {(errors as Record<string, string | undefined>)
                        .product_ids && (
                        <p className="mt-2 text-sm text-red-600">
                            {
                                (errors as Record<string, string | undefined>)
                                    .product_ids
                            }
                        </p>
                    )}
                </CardBody>
            </Card>
            <Card>
                {counts.data.length === 0 ? (
                    <EmptyState icon={ClipboardCheck} title="No counts yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Count</TH>
                                <TH>Warehouse</TH>
                                <TH className="text-right">Items</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {counts.data.map((count) => (
                                <TR key={count.id}>
                                    <TD>
                                        <Link
                                            href={show.url(count.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {count.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {count.user} ·{' '}
                                            {formatDateTime(count.created_at)}
                                        </p>
                                    </TD>
                                    <TD>{count.warehouse}</TD>
                                    <TD className="text-right tabular-nums">
                                        {count.items_count}
                                    </TD>
                                    <TD>
                                        <Badge tone={tones[count.status]}>
                                            {count.status_label}
                                        </Badge>
                                        {count.reviewer && (
                                            <p className="text-xs text-slate-500">
                                                by {count.reviewer}
                                            </p>
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={counts} />
            </Card>
        </>
    );
}
