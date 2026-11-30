import { useForm } from '@inertiajs/react';
import { HandCoins } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { store } from '@/routes/remittances';
import type { Paginated } from '@/types';

type Pending = {
    cash: string;
    cheques_total: string;
    cheques_count: number;
    other: string;
    payments_count: number;
};
type AgentPending = {
    id: number;
    code: string;
    name: string;
    pending: Pending;
};
type RemittanceRow = {
    id: number;
    number: string;
    agent: string;
    receiver: string;
    cash_expected: string;
    cash_received: string;
    cheques_total: string;
    cheques_count: number;
    other_total: string;
    variance: string;
    notes: string | null;
    created_at: string | null;
};

function ReceiveDialog({
    agent,
    hasOpenSession,
    onClose,
}: {
    agent: AgentPending;
    hasOpenSession: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        agent_id: agent.id,
        cash_received: agent.pending.cash,
        notes: '',
    });
    const variance =
        Number(data.cash_received || 0) - Number(agent.pending.cash);

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={`Receive remittance from ${agent.name}`}
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <div className="grid grid-cols-3 gap-2 rounded-lg bg-slate-50 p-3 text-sm">
                    <div>
                        <p className="text-slate-500">Cash expected</p>
                        <p className="font-semibold tabular-nums">
                            {formatMoney(agent.pending.cash)}
                        </p>
                    </div>
                    <div>
                        <p className="text-slate-500">Cheques</p>
                        <p className="font-semibold tabular-nums">
                            {agent.pending.cheques_count} ·{' '}
                            {formatMoney(agent.pending.cheques_total)}
                        </p>
                    </div>
                    <div>
                        <p className="text-slate-500">GCash / bank</p>
                        <p className="font-semibold tabular-nums">
                            {formatMoney(agent.pending.other)}
                        </p>
                    </div>
                </div>
                <Field
                    label="Cash counted"
                    error={errors.cash_received}
                    hint={
                        hasOpenSession
                            ? 'Goes into your open register drawer.'
                            : 'You have no open register session; the cash is recorded but not added to a drawer.'
                    }
                >
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        autoFocus
                        value={data.cash_received}
                        onChange={(e) =>
                            setData('cash_received', e.target.value)
                        }
                        className="text-lg"
                    />
                </Field>
                {Math.abs(variance) >= 0.005 && (
                    <p
                        className={
                            variance < 0
                                ? 'rounded-lg bg-red-50 p-2 text-sm text-red-700'
                                : 'rounded-lg bg-amber-50 p-2 text-sm text-amber-800'
                        }
                    >
                        {variance < 0 ? 'Short' : 'Over'} by{' '}
                        {formatMoney(Math.abs(variance))}
                    </p>
                )}
                <Field label="Notes" error={errors.notes}>
                    <Input
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                {(errors as Record<string, string | undefined>).agent_id && (
                    <p className="text-sm text-red-600">
                        {
                            (errors as Record<string, string | undefined>)
                                .agent_id
                        }
                    </p>
                )}
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Confirm remittance
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function RemittancesIndex({
    agents,
    remittances,
    hasOpenSession,
}: {
    agents: AgentPending[];
    remittances: Paginated<RemittanceRow>;
    hasOpenSession: boolean;
}) {
    const [receiving, setReceiving] = useState<AgentPending | null>(null);

    return (
        <>
            <PageHeader
                title="Remittances"
                description="Agents turn over the cash and cheques they collected in the field."
            />
            <Card className="mb-6">
                <CardHeader title="Waiting to be remitted" />
                {agents.length === 0 ? (
                    <EmptyState
                        icon={HandCoins}
                        title="Nothing to remit"
                        description="All field collections have been turned over."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Agent</TH>
                                <TH className="text-right">Cash</TH>
                                <TH className="text-right">Cheques</TH>
                                <TH className="text-right">GCash / bank</TH>
                                <TH className="w-32" />
                            </tr>
                        </THead>
                        <TBody>
                            {agents.map((agent) => (
                                <TR key={agent.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {agent.name}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {agent.code} ·{' '}
                                            {agent.pending.payments_count}{' '}
                                            payment(s)
                                        </p>
                                    </TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(agent.pending.cash)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {agent.pending.cheques_count > 0
                                            ? `${agent.pending.cheques_count} · ${formatMoney(agent.pending.cheques_total)}`
                                            : '—'}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {Number(agent.pending.other)
                                            ? formatMoney(agent.pending.other)
                                            : '—'}
                                    </TD>
                                    <TD className="text-right">
                                        <Button
                                            size="sm"
                                            onClick={() => setReceiving(agent)}
                                        >
                                            Receive
                                        </Button>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>

            <Card>
                <CardHeader title="History" />
                {remittances.data.length === 0 ? (
                    <p className="p-5 text-sm text-slate-500">
                        No remittances yet.
                    </p>
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Remittance</TH>
                                <TH>Agent</TH>
                                <TH className="text-right">Expected</TH>
                                <TH className="text-right">Received</TH>
                                <TH className="text-right">Variance</TH>
                                <TH className="text-right">Cheques</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {remittances.data.map((remittance) => (
                                <TR key={remittance.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {remittance.number}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {formatDateTime(
                                                remittance.created_at,
                                            )}{' '}
                                            · by {remittance.receiver}
                                        </p>
                                    </TD>
                                    <TD>{remittance.agent}</TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(remittance.cash_expected)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(remittance.cash_received)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {Number(remittance.variance) === 0 ? (
                                            <Badge tone="green">OK</Badge>
                                        ) : (
                                            <Badge tone="red">
                                                {formatMoney(
                                                    remittance.variance,
                                                )}
                                            </Badge>
                                        )}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {remittance.cheques_count > 0
                                            ? `${remittance.cheques_count} · ${formatMoney(remittance.cheques_total)}`
                                            : '—'}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={remittances} />
            </Card>
            {receiving && (
                <ReceiveDialog
                    agent={receiving}
                    hasOpenSession={hasOpenSession}
                    onClose={() => setReceiving(null)}
                />
            )}
        </>
    );
}
