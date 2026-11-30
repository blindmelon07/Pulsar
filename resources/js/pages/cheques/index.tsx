import { router } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { bounce, clear, deposit, index } from '@/routes/cheques';
import type { Option, Paginated } from '@/types';

type ChequeRow = {
    id: number;
    customer: string;
    bank: string;
    cheque_number: string;
    cheque_date: string;
    is_post_dated: boolean;
    amount: string;
    status: string;
    status_label: string;
    received_by: string;
    invoices: string[];
    notes: string | null;
};

const tones: Record<string, BadgeTone> = {
    pending: 'blue',
    deposited: 'amber',
    cleared: 'green',
    bounced: 'red',
};

export default function ChequesIndex({
    cheques,
    status,
    statuses,
    totals,
}: {
    cheques: Paginated<ChequeRow>;
    status: string | null;
    statuses: Option[];
    totals: { on_hand: number; post_dated: number; deposited: number };
}) {
    function act(url: string, data: Record<string, string> = {}) {
        router.post(url, data, { preserveScroll: true });
    }

    function markBounced(cheque: ChequeRow) {
        const notes = window.prompt(
            `Why did cheque #${cheque.cheque_number} bounce?`,
            'Insufficient funds',
        );

        if (notes) {
            act(bounce.url(cheque.id), { notes });
        }
    }

    return (
        <>
            <PageHeader
                title="Cheques"
                description="Customer cheques collected in the field. A bounced cheque reopens the invoices it paid."
                actions={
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
                }
            />
            <div className="mb-4 grid gap-4 sm:grid-cols-3">
                <Card className="p-4">
                    <p className="text-sm text-slate-500">On hand</p>
                    <p className="text-xl font-semibold tabular-nums">
                        {formatMoney(totals.on_hand)}
                    </p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-slate-500">
                        Of which post-dated
                    </p>
                    <p className="text-xl font-semibold tabular-nums">
                        {formatMoney(totals.post_dated)}
                    </p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-slate-500">
                        Deposited, not yet cleared
                    </p>
                    <p className="text-xl font-semibold tabular-nums">
                        {formatMoney(totals.deposited)}
                    </p>
                </Card>
            </div>
            <Card>
                {cheques.data.length === 0 ? (
                    <EmptyState icon={Landmark} title="No cheques" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Cheque</TH>
                                <TH>Customer</TH>
                                <TH>Date</TH>
                                <TH className="text-right">Amount</TH>
                                <TH>Status</TH>
                                <TH className="w-56" />
                            </tr>
                        </THead>
                        <TBody>
                            {cheques.data.map((cheque) => (
                                <TR key={cheque.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {cheque.bank} #
                                            {cheque.cheque_number}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {cheque.invoices.join(', ')} · by{' '}
                                            {cheque.received_by}
                                        </p>
                                    </TD>
                                    <TD>{cheque.customer}</TD>
                                    <TD className="whitespace-nowrap">
                                        {cheque.cheque_date}
                                        {cheque.is_post_dated &&
                                            cheque.status === 'pending' && (
                                                <Badge
                                                    tone="violet"
                                                    className="ml-1"
                                                >
                                                    PDC
                                                </Badge>
                                            )}
                                    </TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(cheque.amount)}
                                    </TD>
                                    <TD>
                                        <Badge tone={tones[cheque.status]}>
                                            {cheque.status_label}
                                        </Badge>
                                        {cheque.notes && (
                                            <p className="text-xs text-slate-500">
                                                {cheque.notes}
                                            </p>
                                        )}
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end gap-1">
                                            {cheque.status === 'pending' && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        cheque.is_post_dated
                                                    }
                                                    onClick={() =>
                                                        act(
                                                            deposit.url(
                                                                cheque.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    Deposit
                                                </Button>
                                            )}
                                            {cheque.status === 'deposited' && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        act(
                                                            clear.url(
                                                                cheque.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    Cleared
                                                </Button>
                                            )}
                                            {(cheque.status === 'pending' ||
                                                cheque.status ===
                                                    'deposited') && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-red-600"
                                                    onClick={() =>
                                                        markBounced(cheque)
                                                    }
                                                >
                                                    Bounced
                                                </Button>
                                            )}
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={cheques} />
            </Card>
        </>
    );
}
