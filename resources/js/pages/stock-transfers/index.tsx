import { Link, router } from '@inertiajs/react';
import { ArrowRightLeft, Plus } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/stock-transfers';
import type { Option, Paginated } from '@/types';

type TransferRow = {
    id: number;
    number: string;
    from: string;
    to: string;
    items_count: number;
    status: string;
    status_label: string;
    user: string;
    created_at: string | null;
};

const tones: Record<string, BadgeTone> = {
    draft: 'gray',
    in_transit: 'amber',
    received: 'green',
    cancelled: 'red',
};

export default function StockTransfersIndex({
    transfers,
    status,
    statuses,
}: {
    transfers: Paginated<TransferRow>;
    status: string | null;
    statuses: Option[];
}) {
    return (
        <>
            <PageHeader
                title="Stock transfers"
                description="Move stock between warehouses, including loading vans. Stock is in transit between dispatch and receipt."
                actions={
                    <>
                        <Select
                            className="w-44"
                            value={status ?? ''}
                            onChange={(e) =>
                                router.get(
                                    index.url(),
                                    { status: e.target.value || undefined },
                                    { preserveState: true, replace: true },
                                )
                            }
                        >
                            <option value="">All statuses</option>
                            {statuses.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </Select>
                        <Link href={create.url()} className={buttonClasses()}>
                            <Plus />
                            New transfer
                        </Link>
                    </>
                }
            />
            <Card>
                {transfers.data.length === 0 ? (
                    <EmptyState
                        icon={ArrowRightLeft}
                        title="No transfers yet"
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Transfer</TH>
                                <TH>From → to</TH>
                                <TH className="text-right">Items</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {transfers.data.map((transfer) => (
                                <TR key={transfer.id}>
                                    <TD>
                                        <Link
                                            href={show.url(transfer.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {transfer.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {transfer.user} ·{' '}
                                            {formatDateTime(
                                                transfer.created_at,
                                            )}
                                        </p>
                                    </TD>
                                    <TD>
                                        {transfer.from} → {transfer.to}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {transfer.items_count}
                                    </TD>
                                    <TD>
                                        <Badge tone={tones[transfer.status]}>
                                            {transfer.status_label}
                                        </Badge>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={transfers} />
            </Card>
        </>
    );
}
