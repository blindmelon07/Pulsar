import { router, useForm } from '@inertiajs/react';
import { PackageCheck, Send, X } from 'lucide-react';
import type { FormEvent } from 'react';
import type {
    TransferProduct,
    TransferWarehouse,
} from '@/components/distribution/transfer-editor';
import { TransferEditor } from '@/components/distribution/transfer-editor';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatQuantity } from '@/lib/format';
import {
    cancel,
    dispatch,
    index,
    receive,
    update,
} from '@/routes/stock-transfers';

type Transfer = {
    id: number;
    number: string;
    from_warehouse_id: number;
    to_warehouse_id: number;
    from: string;
    to: string;
    status: string;
    status_label: string;
    user: string;
    dispatched_at: string | null;
    received_at: string | null;
    notes: string | null;
};

type Item = {
    id: number;
    product_id: number;
    sku: string;
    name: string;
    unit: string;
    quantity: number;
    received_quantity: number | null;
};

const tones: Record<string, BadgeTone> = {
    draft: 'gray',
    in_transit: 'amber',
    received: 'green',
    cancelled: 'red',
};

export default function StockTransferShow({
    transfer,
    items,
    warehouses,
    products,
}: {
    transfer: Transfer;
    items: Item[];
    warehouses: TransferWarehouse[];
    products: TransferProduct[];
}) {
    const receiveForm = useForm({
        received: Object.fromEntries(
            items.map((item) => [String(item.id), String(item.quantity)]),
        ) as Record<string, string>,
    });
    const errorMap = receiveForm.errors as Record<string, string | undefined>;

    function submitReceipt(event: FormEvent) {
        event.preventDefault();
        receiveForm.post(receive.url(transfer.id), { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title={`Transfer ${transfer.number}`}
                description={`${transfer.from} → ${transfer.to} · by ${transfer.user}`}
                backHref={index.url()}
                actions={
                    <>
                        <Badge tone={tones[transfer.status]}>
                            {transfer.status_label}
                        </Badge>
                        {transfer.status === 'draft' && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            cancel.url(transfer.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <X />
                                    Cancel
                                </Button>
                                <Button
                                    onClick={() =>
                                        router.post(
                                            dispatch.url(transfer.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Send />
                                    Dispatch
                                </Button>
                            </>
                        )}
                    </>
                }
            />

            {transfer.status === 'draft' ? (
                <Card className="max-w-3xl">
                    <CardHeader
                        title="Draft"
                        description="Stock does not move until the transfer is dispatched."
                    />
                    <CardBody>
                        <TransferEditor
                            url={update.url(transfer.id)}
                            method="put"
                            warehouses={warehouses}
                            products={products}
                            initial={{
                                from_warehouse_id: transfer.from_warehouse_id,
                                to_warehouse_id: transfer.to_warehouse_id,
                                notes: transfer.notes ?? '',
                                items: items.map((item) => ({
                                    product_id: item.product_id,
                                    quantity: String(item.quantity),
                                })),
                            }}
                        />
                    </CardBody>
                </Card>
            ) : (
                <Card className="max-w-3xl">
                    <CardHeader
                        title="Items"
                        description={[
                            transfer.dispatched_at &&
                                `Dispatched ${formatDateTime(transfer.dispatched_at)}`,
                            transfer.received_at &&
                                `received ${formatDateTime(transfer.received_at)}`,
                        ]
                            .filter(Boolean)
                            .join(', ')}
                    />
                    <form onSubmit={submitReceipt}>
                        <Table>
                            <THead>
                                <tr>
                                    <TH>Product</TH>
                                    <TH className="text-right">Sent</TH>
                                    <TH className="w-40 text-right">
                                        Received
                                    </TH>
                                </tr>
                            </THead>
                            <TBody>
                                {items.map((item) => {
                                    const short =
                                        item.received_quantity !== null &&
                                        item.received_quantity < item.quantity;

                                    return (
                                        <TR key={item.id}>
                                            <TD>
                                                <span className="font-medium text-slate-900">
                                                    {item.name}
                                                </span>
                                                <p className="text-xs text-slate-500">
                                                    {item.sku}
                                                </p>
                                                {errorMap[
                                                    `received.${item.id}`
                                                ] && (
                                                    <p className="text-xs text-red-600">
                                                        {
                                                            errorMap[
                                                                `received.${item.id}`
                                                            ]
                                                        }
                                                    </p>
                                                )}
                                            </TD>
                                            <TD className="text-right tabular-nums">
                                                {formatQuantity(item.quantity)}{' '}
                                                {item.unit}
                                            </TD>
                                            <TD className="text-right tabular-nums">
                                                {transfer.status ===
                                                'in_transit' ? (
                                                    <Input
                                                        type="number"
                                                        min="0"
                                                        max={item.quantity}
                                                        step="any"
                                                        className="h-9 text-right"
                                                        value={
                                                            receiveForm.data
                                                                .received[
                                                                String(item.id)
                                                            ]
                                                        }
                                                        onChange={(e) =>
                                                            receiveForm.setData(
                                                                'received',
                                                                {
                                                                    ...receiveForm
                                                                        .data
                                                                        .received,
                                                                    [String(
                                                                        item.id,
                                                                    )]:
                                                                        e.target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                        aria-label={`Received quantity of ${item.name}`}
                                                    />
                                                ) : item.received_quantity ===
                                                  null ? (
                                                    '—'
                                                ) : (
                                                    <span
                                                        className={
                                                            short
                                                                ? 'font-medium text-red-600'
                                                                : ''
                                                        }
                                                    >
                                                        {formatQuantity(
                                                            item.received_quantity,
                                                        )}{' '}
                                                        {item.unit}
                                                        {short && (
                                                            <span className="block text-xs">
                                                                short{' '}
                                                                {formatQuantity(
                                                                    item.quantity -
                                                                        item.received_quantity,
                                                                )}
                                                            </span>
                                                        )}
                                                    </span>
                                                )}
                                            </TD>
                                        </TR>
                                    );
                                })}
                            </TBody>
                        </Table>
                        {transfer.status === 'in_transit' && (
                            <div className="flex items-center justify-between gap-4 border-t border-slate-100 p-4">
                                <p className="text-xs text-slate-500">
                                    Anything not received is recorded as lost in
                                    transit.
                                </p>
                                <Button
                                    type="submit"
                                    disabled={receiveForm.processing}
                                >
                                    <PackageCheck />
                                    Receive at {transfer.to}
                                </Button>
                            </div>
                        )}
                    </form>
                </Card>
            )}
        </>
    );
}
