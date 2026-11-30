import { router, useForm } from '@inertiajs/react';
import { Check, Save, Send, X } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import { approve, index, reject, update } from '@/routes/stock-counts';

type Count = {
    id: number;
    number: string;
    warehouse: string;
    status: string;
    status_label: string;
    user: string;
    reviewer: string | null;
    review_notes: string | null;
    notes: string | null;
    created_at: string | null;
};

type Item = {
    id: number;
    sku: string;
    name: string;
    unit: string;
    system_quantity: number | null;
    counted_quantity: number | null;
    variance: number | null;
    variance_value: number | null;
};

const tones: Record<string, BadgeTone> = {
    counting: 'blue',
    submitted: 'amber',
    approved: 'green',
    rejected: 'red',
};

export default function StockCountShow({
    count,
    items,
    can,
}: {
    count: Count;
    items: Item[];
    can: { count: boolean; review: boolean };
}) {
    const form = useForm({
        counted: Object.fromEntries(
            items.map((item) => [
                String(item.id),
                item.counted_quantity === null
                    ? ''
                    : String(item.counted_quantity),
            ]),
        ) as Record<string, string>,
        submit: false,
    });
    const errorMap = form.errors as Record<string, string | undefined>;
    const entered = Object.values(form.data.counted).filter(
        (value) => value !== '',
    ).length;
    const varianceValue = items.reduce(
        (sum, item) => sum + (item.variance_value ?? 0),
        0,
    );

    function save(submitForApproval: boolean) {
        if (
            submitForApproval &&
            !window.confirm('Submit the count? It can no longer be changed.')
        ) {
            return;
        }

        form.transform((data) => ({ ...data, submit: submitForApproval }));
        form.put(update.url(count.id), { preserveScroll: true });
    }

    function review(isApproval: boolean) {
        const notes =
            window.prompt(
                isApproval
                    ? 'Approval notes (optional)'
                    : 'Why is the count rejected?',
            ) ?? '';

        if (!isApproval && notes.trim() === '') {
            return;
        }

        router.post(
            isApproval ? approve.url(count.id) : reject.url(count.id),
            { review_notes: notes },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <PageHeader
                title={`Count ${count.number}`}
                description={`${count.warehouse} · started by ${count.user} ${formatDateTime(count.created_at)}${count.notes ? ` · ${count.notes}` : ''}`}
                backHref={index.url()}
                actions={
                    <>
                        <Badge tone={tones[count.status]}>
                            {count.status_label}
                        </Badge>
                        {can.count && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => save(false)}
                                    disabled={form.processing}
                                >
                                    <Save />
                                    Save progress
                                </Button>
                                <Button
                                    onClick={() => save(true)}
                                    disabled={
                                        form.processing ||
                                        entered < items.length
                                    }
                                >
                                    <Send />
                                    Submit ({entered}/{items.length})
                                </Button>
                            </>
                        )}
                        {can.review && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => review(false)}
                                >
                                    <X />
                                    Reject
                                </Button>
                                <Button onClick={() => review(true)}>
                                    <Check />
                                    Approve and post
                                </Button>
                            </>
                        )}
                    </>
                }
            />
            {can.count && (
                <p className="-mt-3 mb-4 text-sm text-slate-500">
                    This is a blind count: system quantities stay hidden until
                    it is submitted. Enter 0 for items not found.
                </p>
            )}
            {errorMap.count && (
                <p className="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                    {errorMap.count}
                </p>
            )}
            {count.review_notes && (
                <p className="mb-4 rounded-lg bg-slate-100 p-3 text-sm">
                    Review: {count.review_notes}
                </p>
            )}

            <Card>
                <Table>
                    <THead>
                        <tr>
                            <TH>Product</TH>
                            {!can.count && (
                                <TH className="text-right">System</TH>
                            )}
                            <TH className="w-40 text-right">Counted</TH>
                            {!can.count && (
                                <TH className="text-right">Variance</TH>
                            )}
                            {!can.count && (
                                <TH className="text-right">Value</TH>
                            )}
                        </tr>
                    </THead>
                    <TBody>
                        {items.map((item) => (
                            <TR key={item.id}>
                                <TD>
                                    <span className="font-medium text-slate-900">
                                        {item.name}
                                    </span>
                                    <p className="text-xs text-slate-500">
                                        {item.sku}
                                    </p>
                                </TD>
                                {!can.count && (
                                    <TD className="text-right tabular-nums">
                                        {formatQuantity(item.system_quantity)}{' '}
                                        {item.unit}
                                    </TD>
                                )}
                                <TD className="text-right tabular-nums">
                                    {can.count ? (
                                        <Input
                                            type="number"
                                            min="0"
                                            step="any"
                                            className="h-9 text-right"
                                            value={
                                                form.data.counted[
                                                    String(item.id)
                                                ]
                                            }
                                            onChange={(e) =>
                                                form.setData('counted', {
                                                    ...form.data.counted,
                                                    [String(item.id)]:
                                                        e.target.value,
                                                })
                                            }
                                            aria-label={`Counted quantity of ${item.name}`}
                                        />
                                    ) : (
                                        `${formatQuantity(item.counted_quantity)} ${item.unit}`
                                    )}
                                </TD>
                                {!can.count && (
                                    <>
                                        <TD className="text-right tabular-nums">
                                            {item.variance === 0 ? (
                                                '—'
                                            ) : (
                                                <span
                                                    className={
                                                        (item.variance ?? 0) < 0
                                                            ? 'font-medium text-red-600'
                                                            : 'font-medium text-emerald-700'
                                                    }
                                                >
                                                    {(item.variance ?? 0) > 0
                                                        ? '+'
                                                        : ''}
                                                    {formatQuantity(
                                                        item.variance,
                                                    )}
                                                </span>
                                            )}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {item.variance_value
                                                ? formatMoney(
                                                      item.variance_value,
                                                  )
                                                : '—'}
                                        </TD>
                                    </>
                                )}
                            </TR>
                        ))}
                        {!can.count && (
                            <TR className="bg-slate-50 font-semibold">
                                <TD colSpan={4}>Net variance at cost</TD>
                                <TD
                                    className={
                                        varianceValue < 0
                                            ? 'text-right text-red-600 tabular-nums'
                                            : 'text-right tabular-nums'
                                    }
                                >
                                    {formatMoney(varianceValue)}
                                </TD>
                            </TR>
                        )}
                    </TBody>
                </Table>
            </Card>
        </>
    );
}
