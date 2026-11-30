import { Link, router } from '@inertiajs/react';
import { Pencil, Plus, UserRound } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { create, edit, index } from '@/routes/agents';

type AgentRow = {
    id: number;
    code: string;
    name: string;
    email: string;
    phone: string | null;
    types: string[];
    is_driver: boolean;
    territory: string | null;
    van: string | null;
    commission_rate: string;
    is_active: boolean;
    performance: {
        sales: string;
        sales_target: string;
        collections: string;
        collection_target: string;
        commission: string;
    };
    driver: {
        trips: number;
        deliveries: number;
        delivered: number;
        partial: number;
        failed: number;
        success_rate: number | null;
    } | null;
    unremitted_cash: string;
};

function Progress({ value, target }: { value: string; target: string }) {
    const goal = Number(target);
    const percent = goal > 0 ? Math.min(100, (Number(value) / goal) * 100) : 0;

    return (
        <div className="min-w-32">
            <p className="text-sm font-medium tabular-nums">
                {formatMoney(value)}
            </p>
            {goal > 0 ? (
                <>
                    <div className="mt-1 h-1.5 rounded-full bg-slate-100">
                        <div
                            className={
                                percent >= 100
                                    ? 'h-1.5 rounded-full bg-emerald-500'
                                    : 'h-1.5 rounded-full bg-primary'
                            }
                            style={{ width: `${percent}%` }}
                        />
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {percent.toFixed(0)}% of {formatMoney(target)}
                    </p>
                </>
            ) : (
                <p className="text-xs text-slate-400">No target</p>
            )}
        </div>
    );
}

export default function AgentsIndex({
    agents,
    month,
}: {
    agents: AgentRow[];
    month: string;
}) {
    const drivers = agents.filter((agent) => agent.driver !== null);

    return (
        <>
            <PageHeader
                title="Agents"
                description="Sales agents, drivers and collectors, with this month's numbers."
                actions={
                    <>
                        <Input
                            type="month"
                            className="w-44"
                            value={month}
                            onChange={(e) =>
                                router.get(
                                    index.url(),
                                    { month: e.target.value },
                                    { preserveState: true, replace: true },
                                )
                            }
                            aria-label="Month"
                        />
                        <Link href={create.url()} className={buttonClasses()}>
                            <Plus />
                            New agent
                        </Link>
                    </>
                }
            />

            <Card className="mb-6">
                {agents.length === 0 ? (
                    <EmptyState
                        icon={UserRound}
                        title="No agents yet"
                        description="Create a user first, then set them up as an agent."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Agent</TH>
                                <TH>Territory / van</TH>
                                <TH>Sales</TH>
                                <TH>Collections</TH>
                                <TH className="text-right">Commission</TH>
                                <TH className="text-right">Cash on hand</TH>
                                <TH className="w-12" />
                            </tr>
                        </THead>
                        <TBody>
                            {agents.map((agent) => (
                                <TR key={agent.id}>
                                    <TD>
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium text-slate-900">
                                                {agent.name}
                                            </span>
                                            {!agent.is_active && (
                                                <StatusBadge active={false} />
                                            )}
                                        </div>
                                        <p className="text-xs text-slate-500">
                                            {agent.code} ·{' '}
                                            {agent.types.join(', ') ||
                                                'No role'}
                                        </p>
                                    </TD>
                                    <TD>
                                        {agent.territory ?? '—'}
                                        {agent.van && (
                                            <p className="text-xs text-slate-500">
                                                Van: {agent.van}
                                            </p>
                                        )}
                                    </TD>
                                    <TD>
                                        <Progress
                                            value={agent.performance.sales}
                                            target={
                                                agent.performance.sales_target
                                            }
                                        />
                                    </TD>
                                    <TD>
                                        <Progress
                                            value={
                                                agent.performance.collections
                                            }
                                            target={
                                                agent.performance
                                                    .collection_target
                                            }
                                        />
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(
                                            agent.performance.commission,
                                        )}
                                        <p className="text-xs text-slate-500">
                                            {agent.commission_rate}% of
                                            collections
                                        </p>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {Number(agent.unremitted_cash) > 0 ? (
                                            <Badge tone="amber">
                                                {formatMoney(
                                                    agent.unremitted_cash,
                                                )}
                                            </Badge>
                                        ) : (
                                            '—'
                                        )}
                                    </TD>
                                    <TD>
                                        <Link
                                            href={edit.url(agent.id)}
                                            className={buttonClasses(
                                                'ghost',
                                                'icon',
                                            )}
                                            aria-label="Edit"
                                        >
                                            <Pencil />
                                        </Link>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>

            {drivers.length > 0 && (
                <Card>
                    <div className="border-b border-slate-100 px-5 py-4">
                        <h2 className="font-semibold">Driver KPI</h2>
                        <p className="text-sm text-slate-500">
                            Delivery outcomes on completed trips this month.
                        </p>
                    </div>
                    <Table>
                        <THead>
                            <tr>
                                <TH>Driver</TH>
                                <TH className="text-right">Trips</TH>
                                <TH className="text-right">Deliveries</TH>
                                <TH className="text-right">Delivered</TH>
                                <TH className="text-right">Partial</TH>
                                <TH className="text-right">Failed</TH>
                                <TH className="text-right">Success rate</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {drivers.map((agent) => (
                                <TR key={agent.id}>
                                    <TD className="font-medium text-slate-900">
                                        {agent.name}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {agent.driver?.trips}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {agent.driver?.deliveries}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {agent.driver?.delivered}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {agent.driver?.partial}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {agent.driver?.failed}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {agent.driver?.success_rate === null ||
                                        agent.driver?.success_rate ===
                                            undefined ? (
                                            '—'
                                        ) : (
                                            <Badge
                                                tone={
                                                    agent.driver.success_rate >=
                                                    95
                                                        ? 'green'
                                                        : agent.driver
                                                                .success_rate >=
                                                            85
                                                          ? 'amber'
                                                          : 'red'
                                                }
                                            >
                                                {agent.driver.success_rate}%
                                            </Badge>
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                </Card>
            )}
        </>
    );
}
