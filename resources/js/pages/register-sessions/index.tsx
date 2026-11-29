import { Link } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { show } from '@/routes/register-sessions';
import type { Paginated } from '@/types';

type SessionRow = {
    id: number;
    register: string;
    cashier: string;
    opened_at: string;
    closed_at: string | null;
    sales_count: number;
    expected_cash: string | null;
    counted_cash: string | null;
    variance: string | null;
};

export default function RegisterSessionsIndex({
    sessions,
}: {
    sessions: Paginated<SessionRow>;
}) {
    return (
        <>
            <PageHeader
                title="Register sessions"
                description="Cashier shifts with their cash count at closing."
            />
            <Card>
                {sessions.data.length === 0 ? (
                    <EmptyState icon={Clock} title="No sessions yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Register</TH>
                                <TH>Cashier</TH>
                                <TH>Opened</TH>
                                <TH>Closed</TH>
                                <TH className="text-right">Sales</TH>
                                <TH className="text-right">Expected</TH>
                                <TH className="text-right">Counted</TH>
                                <TH className="text-right">Variance</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {sessions.data.map((session) => {
                                const variance = Number(session.variance ?? 0);

                                return (
                                    <TR key={session.id}>
                                        <TD>
                                            <Link
                                                href={show.url(session.id)}
                                                className="font-medium text-slate-900 hover:text-primary"
                                            >
                                                {session.register}
                                            </Link>
                                        </TD>
                                        <TD>{session.cashier}</TD>
                                        <TD className="whitespace-nowrap">
                                            {formatDateTime(session.opened_at)}
                                        </TD>
                                        <TD className="whitespace-nowrap">
                                            {session.closed_at ? (
                                                formatDateTime(
                                                    session.closed_at,
                                                )
                                            ) : (
                                                <Badge tone="green">Open</Badge>
                                            )}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {session.sales_count}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {session.expected_cash
                                                ? formatMoney(
                                                      session.expected_cash,
                                                  )
                                                : '—'}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {session.counted_cash
                                                ? formatMoney(
                                                      session.counted_cash,
                                                  )
                                                : '—'}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {session.variance === null ? (
                                                '—'
                                            ) : (
                                                <Badge
                                                    tone={
                                                        variance === 0
                                                            ? 'green'
                                                            : 'red'
                                                    }
                                                >
                                                    {formatMoney(variance)}
                                                </Badge>
                                            )}
                                        </TD>
                                    </TR>
                                );
                            })}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={sessions} />
            </Card>
        </>
    );
}
