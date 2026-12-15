import { Link, useForm } from '@inertiajs/react';
import { Lock, PencilLine, ShoppingCart } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select, Textarea } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { queuedSales } from '@/lib/offline-pos';
import { index as posIndex } from '@/routes/pos';
import { close, index } from '@/routes/register-sessions';
import { store as storeCorrection } from '@/routes/register-sessions/corrections';
import { store as storeMovement } from '@/routes/register-sessions/movements';
import type { Option } from '@/types';

type Session = {
    id: number;
    register: string;
    cashier: string;
    closed_by: string | null;
    opened_at: string;
    closed_at: string | null;
    is_open: boolean;
    expected_cash: string | null;
    counted_cash: string | null;
    variance: string | null;
    cash_breakdown: Record<string, number> | null;
    closing_notes: string | null;
};

type Summary = {
    opening_float: string;
    cash_sales: string;
    cash_refunds: string;
    cash_in: string;
    cash_out: string;
    expected_cash: string;
    by_method: { method: string; label: string; amount: string }[];
    sales_count: number;
};

type Movement = {
    id: number;
    type: string;
    type_label: string;
    amount: string;
    reason: string;
    user: string;
    created_at: string | null;
};

type Correction = {
    id: number;
    previous_counted_cash: string;
    counted_cash: string;
    reason: string;
    user: string;
    created_at: string | null;
};

function SummaryRow({
    label,
    value,
    sign = '',
    strong = false,
}: {
    label: string;
    value: string | number;
    sign?: string;
    strong?: boolean;
}) {
    return (
        <div
            className={
                strong
                    ? 'flex justify-between border-t border-slate-100 pt-2 font-semibold'
                    : 'flex justify-between text-sm'
            }
        >
            <span className={strong ? '' : 'text-slate-500'}>{label}</span>
            <span className="tabular-nums">
                {sign}
                {formatMoney(value)}
            </span>
        </div>
    );
}

function denominationLabel(value: number): string {
    return value < 1 ? `${value * 100}¢` : `₱${value.toLocaleString()}`;
}

function CorrectionDialog({
    session,
    denominations,
    onClose,
}: {
    session: Session;
    denominations: number[];
    onClose: () => void;
}) {
    const form = useForm({
        breakdown: Object.fromEntries(
            denominations.map((value) => [
                String(value),
                String(session.cash_breakdown?.[String(value)] ?? ''),
            ]),
        ) as Record<string, string>,
        reason: '',
    });
    const counted = denominations.reduce(
        (sum, value) =>
            sum + value * Number(form.data.breakdown[String(value)] || 0),
        0,
    );
    const errors = form.errors as Record<string, string | undefined>;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(storeCorrection.url(session.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title="Correct the cash count"
            description="Enter the recount. The old count is kept in the history below."
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <div className="grid grid-cols-2 gap-x-3 gap-y-2">
                    {denominations.map((value) => (
                        <label
                            key={value}
                            className="flex items-center gap-2 text-sm"
                        >
                            <span className="w-14 text-right font-medium text-slate-600">
                                {denominationLabel(value)}
                            </span>
                            <span className="text-slate-400">×</span>
                            <Input
                                type="number"
                                min="0"
                                step="1"
                                className="h-9"
                                aria-label={`Count of ${denominationLabel(value)}`}
                                value={form.data.breakdown[String(value)]}
                                onChange={(e) =>
                                    form.setData('breakdown', {
                                        ...form.data.breakdown,
                                        [String(value)]: e.target.value,
                                    })
                                }
                            />
                        </label>
                    ))}
                </div>
                <div className="flex flex-col gap-1 rounded-lg bg-slate-50 p-3 text-sm">
                    <SummaryRow
                        label="Was counted"
                        value={session.counted_cash ?? 0}
                    />
                    <SummaryRow label="Recount" value={counted} />
                    <SummaryRow
                        label="New variance"
                        value={counted - Number(session.expected_cash ?? 0)}
                        strong
                    />
                </div>
                <Field label="Reason" error={form.errors.reason} required>
                    <Input
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        placeholder="e.g. A ₱1,000 bundle was found in the safe"
                    />
                </Field>
                {(errors.breakdown || errors.session) && (
                    <p className="text-sm text-red-600">
                        {errors.breakdown ?? errors.session}
                    </p>
                )}
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        Save correction
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function RegisterSessionShow({
    session,
    summary,
    movements,
    corrections,
    canCorrect,
    denominations,
    movementTypes,
}: {
    session: Session;
    summary: Summary;
    movements: Movement[];
    corrections: Correction[];
    canCorrect: boolean;
    denominations: number[];
    movementTypes: Option[];
}) {
    const [correcting, setCorrecting] = useState(false);
    const [waitingOffline, setWaitingOffline] = useState(0);

    useEffect(() => {
        if (!session.is_open || typeof indexedDB === 'undefined') {
            return;
        }

        void queuedSales()
            .then((sales) =>
                setWaitingOffline(
                    sales.filter(
                        (sale) => sale.register_session_id === session.id,
                    ).length,
                ),
            )
            .catch(() => setWaitingOffline(0));
    }, [session.id, session.is_open]);
    const movementForm = useForm({ type: 'cash_in', amount: '', reason: '' });
    const closeForm = useForm({
        breakdown: Object.fromEntries(
            denominations.map((value) => [String(value), '']),
        ) as Record<string, string>,
        closing_notes: '',
    });

    const counted = denominations.reduce(
        (sum, value) =>
            sum + value * Number(closeForm.data.breakdown[String(value)] || 0),
        0,
    );
    const variance = counted - Number(summary.expected_cash);

    function addMovement(event: FormEvent) {
        event.preventDefault();
        movementForm.post(storeMovement.url(session.id), {
            preserveScroll: true,
            onSuccess: () => movementForm.reset(),
        });
    }

    function closeSession(event: FormEvent) {
        event.preventDefault();
        closeForm.post(close.url(session.id), { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title={`${session.register} — ${session.cashier}`}
                description={`Opened ${formatDateTime(session.opened_at)}${session.closed_at ? ` · closed ${formatDateTime(session.closed_at)} by ${session.closed_by}` : ''}`}
                backHref={index.url()}
                actions={
                    session.is_open ? (
                        <>
                            <Badge tone="green">Open</Badge>
                            <Link
                                href={posIndex.url()}
                                className={buttonClasses()}
                            >
                                <ShoppingCart />
                                Back to POS
                            </Link>
                        </>
                    ) : (
                        <Badge>Closed</Badge>
                    )
                }
            />

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader
                            title="Cash drawer"
                            description={`${summary.sales_count} sale${summary.sales_count === 1 ? '' : 's'} this session`}
                        />
                        <CardBody className="grid gap-6 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <SummaryRow
                                    label="Opening cash"
                                    value={summary.opening_float}
                                />
                                <SummaryRow
                                    label="Cash received"
                                    value={summary.cash_sales}
                                    sign="+"
                                />
                                <SummaryRow
                                    label="Cash refunds"
                                    value={summary.cash_refunds}
                                    sign="−"
                                />
                                <SummaryRow
                                    label="Cash in"
                                    value={summary.cash_in}
                                    sign="+"
                                />
                                <SummaryRow
                                    label="Cash out"
                                    value={summary.cash_out}
                                    sign="−"
                                />
                                <SummaryRow
                                    label="Expected in drawer"
                                    value={summary.expected_cash}
                                    strong
                                />
                                {!session.is_open && (
                                    <>
                                        <SummaryRow
                                            label="Counted"
                                            value={session.counted_cash ?? 0}
                                        />
                                        <div className="flex justify-between text-sm font-semibold">
                                            <span>Variance</span>
                                            <Badge
                                                tone={
                                                    Number(session.variance) ===
                                                    0
                                                        ? 'green'
                                                        : 'red'
                                                }
                                            >
                                                {formatMoney(session.variance)}
                                            </Badge>
                                        </div>
                                    </>
                                )}
                            </div>
                            <div>
                                <p className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    Collected by method
                                </p>
                                {summary.by_method.length === 0 ? (
                                    <p className="text-sm text-slate-500">
                                        No payments yet.
                                    </p>
                                ) : (
                                    <div className="flex flex-col gap-2">
                                        {summary.by_method.map((row) => (
                                            <SummaryRow
                                                key={row.method}
                                                label={row.label}
                                                value={row.amount}
                                            />
                                        ))}
                                    </div>
                                )}
                            </div>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Cash in / out"
                            description="Change fund top-ups, pull-outs and petty cash."
                        />
                        {session.is_open && (
                            <form
                                onSubmit={addMovement}
                                className="grid gap-3 border-b border-slate-100 p-5 sm:grid-cols-[140px_140px_1fr_auto] sm:items-end"
                            >
                                <Field label="Type">
                                    <Select
                                        value={movementForm.data.type}
                                        onChange={(e) =>
                                            movementForm.setData(
                                                'type',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {movementTypes.map((type) => (
                                            <option
                                                key={type.value}
                                                value={type.value}
                                            >
                                                {type.label}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <Field
                                    label="Amount"
                                    error={movementForm.errors.amount}
                                >
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={movementForm.data.amount}
                                        onChange={(e) =>
                                            movementForm.setData(
                                                'amount',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Reason"
                                    error={movementForm.errors.reason}
                                >
                                    <Input
                                        value={movementForm.data.reason}
                                        onChange={(e) =>
                                            movementForm.setData(
                                                'reason',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    disabled={movementForm.processing}
                                >
                                    Record
                                </Button>
                            </form>
                        )}
                        {movements.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                No cash in or out recorded.
                            </p>
                        ) : (
                            <Table>
                                <THead>
                                    <tr>
                                        <TH>Time</TH>
                                        <TH>Type</TH>
                                        <TH>Reason</TH>
                                        <TH>By</TH>
                                        <TH className="text-right">Amount</TH>
                                    </tr>
                                </THead>
                                <TBody>
                                    {movements.map((movement) => (
                                        <TR key={movement.id}>
                                            <TD className="whitespace-nowrap text-slate-500">
                                                {formatDateTime(
                                                    movement.created_at,
                                                )}
                                            </TD>
                                            <TD>{movement.type_label}</TD>
                                            <TD>{movement.reason}</TD>
                                            <TD>{movement.user}</TD>
                                            <TD className="text-right tabular-nums">
                                                {movement.type === 'cash_out'
                                                    ? '−'
                                                    : '+'}
                                                {formatMoney(movement.amount)}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>
                </div>

                <div className="flex flex-col gap-6 self-start">
                    <Card>
                        <CardHeader
                            title={
                                session.is_open
                                    ? 'Close register'
                                    : 'Closing count'
                            }
                            description={
                                session.is_open
                                    ? 'Count every bill and coin in the drawer.'
                                    : (session.closing_notes ?? undefined)
                            }
                            actions={
                                canCorrect && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setCorrecting(true)}
                                    >
                                        <PencilLine />
                                        Correct
                                    </Button>
                                )
                            }
                        />
                        <CardBody>
                            {session.is_open ? (
                                <form
                                    onSubmit={closeSession}
                                    className="flex flex-col gap-3"
                                >
                                    <div className="grid grid-cols-2 gap-x-3 gap-y-2">
                                        {denominations.map((value) => (
                                            <label
                                                key={value}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <span className="w-14 text-right font-medium text-slate-600">
                                                    {denominationLabel(value)}
                                                </span>
                                                <span className="text-slate-400">
                                                    ×
                                                </span>
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="1"
                                                    className="h-9"
                                                    aria-label={`Count of ${denominationLabel(value)}`}
                                                    value={
                                                        closeForm.data
                                                            .breakdown[
                                                            String(value)
                                                        ]
                                                    }
                                                    onChange={(e) =>
                                                        closeForm.setData(
                                                            'breakdown',
                                                            {
                                                                ...closeForm
                                                                    .data
                                                                    .breakdown,
                                                                [String(value)]:
                                                                    e.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                />
                                            </label>
                                        ))}
                                    </div>
                                    <div className="flex flex-col gap-1 rounded-lg bg-slate-50 p-3 text-sm">
                                        <SummaryRow
                                            label="Counted"
                                            value={counted}
                                        />
                                        <SummaryRow
                                            label="Expected"
                                            value={summary.expected_cash}
                                        />
                                        <div className="flex justify-between font-semibold">
                                            <span>Variance</span>
                                            <span
                                                className={
                                                    Math.abs(variance) < 0.005
                                                        ? 'text-emerald-700 tabular-nums'
                                                        : 'text-red-600 tabular-nums'
                                                }
                                            >
                                                {formatMoney(variance)}
                                            </span>
                                        </div>
                                    </div>
                                    <Field
                                        label="Notes"
                                        error={closeForm.errors.closing_notes}
                                    >
                                        <Textarea
                                            rows={2}
                                            value={closeForm.data.closing_notes}
                                            onChange={(e) =>
                                                closeForm.setData(
                                                    'closing_notes',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    {(
                                        closeForm.errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).session && (
                                        <p className="text-sm text-red-600">
                                            {
                                                (
                                                    closeForm.errors as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                ).session
                                            }
                                        </p>
                                    )}
                                    {waitingOffline > 0 && (
                                        <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                                            {waitingOffline} sale
                                            {waitingOffline === 1
                                                ? ''
                                                : 's'}{' '}
                                            from this session{' '}
                                            {waitingOffline === 1
                                                ? 'is'
                                                : 'are'}{' '}
                                            still saved on this device. Open the
                                            POS while online to send them before
                                            closing.
                                        </p>
                                    )}
                                    <Button
                                        type="submit"
                                        variant="danger"
                                        disabled={
                                            closeForm.processing ||
                                            waitingOffline > 0
                                        }
                                    >
                                        <Lock />
                                        Close register
                                    </Button>
                                </form>
                            ) : (
                                <div className="flex flex-col gap-1.5 text-sm">
                                    {denominations
                                        .filter(
                                            (value) =>
                                                (session.cash_breakdown?.[
                                                    String(value)
                                                ] ?? 0) > 0,
                                        )
                                        .map((value) => {
                                            const count =
                                                session.cash_breakdown?.[
                                                    String(value)
                                                ] ?? 0;

                                            return (
                                                <div
                                                    key={value}
                                                    className="flex justify-between"
                                                >
                                                    <span className="text-slate-500">
                                                        {denominationLabel(
                                                            value,
                                                        )}{' '}
                                                        × {count}
                                                    </span>
                                                    <span className="tabular-nums">
                                                        {formatMoney(
                                                            value * count,
                                                        )}
                                                    </span>
                                                </div>
                                            );
                                        })}
                                    <SummaryRow
                                        label="Total counted"
                                        value={session.counted_cash ?? 0}
                                        strong
                                    />
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {corrections.length > 0 && (
                        <Card>
                            <CardHeader
                                title="Corrections"
                                description="Recounts after closing, newest first."
                            />
                            <ul className="divide-y divide-slate-100">
                                {corrections.map((correction) => (
                                    <li
                                        key={correction.id}
                                        className="flex flex-col gap-0.5 px-5 py-3 text-sm"
                                    >
                                        <span className="font-medium tabular-nums">
                                            {formatMoney(
                                                correction.previous_counted_cash,
                                            )}{' '}
                                            →{' '}
                                            {formatMoney(
                                                correction.counted_cash,
                                            )}
                                        </span>
                                        <span className="text-slate-600">
                                            {correction.reason}
                                        </span>
                                        <span className="text-xs text-slate-500">
                                            {correction.user} ·{' '}
                                            {formatDateTime(
                                                correction.created_at,
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>
            </div>

            {correcting && (
                <CorrectionDialog
                    session={session}
                    denominations={denominations}
                    onClose={() => setCorrecting(false)}
                />
            )}
        </>
    );
}
