import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight, History, Search, X } from 'lucide-react';
import { Fragment, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatDateTime } from '@/lib/format';
import { index } from '@/routes/audit-log';
import type { IdName, Option, Paginated } from '@/types';

type Values = Record<string, unknown> | null;

type LogRow = {
    id: number;
    created_at: string;
    user: string | null;
    event: string;
    event_label: string;
    type: string | null;
    type_label: string | null;
    auditable_id: number | null;
    description: string | null;
    old_values: Values;
    new_values: Values;
    ip_address: string | null;
    user_agent: string | null;
};

type Filters = {
    search: string;
    user: number | null;
    type: string | null;
    id: number | null;
    event: string | null;
    from: string | null;
    to: string | null;
};

const eventTones: Record<string, BadgeTone> = {
    created: 'green',
    updated: 'blue',
    deleted: 'red',
    login: 'gray',
    logout: 'gray',
    login_failed: 'red',
    roles_changed: 'violet',
    permissions_changed: 'violet',
};

function show(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (Array.isArray(value)) {
        return value.length ? value.join(', ') : '—';
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value as string | number | boolean);
}

function Changes({ log }: { log: LogRow }) {
    const keys = Array.from(
        new Set([
            ...Object.keys(log.old_values ?? {}),
            ...Object.keys(log.new_values ?? {}),
        ]),
    );

    return (
        <div className="grid gap-3 bg-slate-50/70 px-5 py-4 text-sm">
            {keys.length > 0 ? (
                <table className="w-full text-left">
                    <thead className="text-xs tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th className="w-48 py-1 pr-4 font-medium">
                                Field
                            </th>
                            {log.old_values && (
                                <th className="py-1 pr-4 font-medium">
                                    Before
                                </th>
                            )}
                            {log.new_values && (
                                <th className="py-1 font-medium">After</th>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {keys.map((key) => (
                            <tr key={key} className="align-top">
                                <td className="py-1 pr-4 font-mono text-xs text-slate-600">
                                    {key}
                                </td>
                                {log.old_values && (
                                    <td className="py-1 pr-4 break-all text-red-700">
                                        {show(log.old_values[key])}
                                    </td>
                                )}
                                {log.new_values && (
                                    <td className="py-1 break-all text-emerald-700">
                                        {show(log.new_values[key])}
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            ) : (
                <p className="text-slate-500">No field changes recorded.</p>
            )}
            <p className="text-xs text-slate-500">
                {[log.ip_address && `IP ${log.ip_address}`, log.user_agent]
                    .filter(Boolean)
                    .join(' · ')}
            </p>
        </div>
    );
}

export default function AuditLogIndex({
    logs,
    filters: initialFilters,
    users,
    types,
    events,
}: {
    logs: Paginated<LogRow>;
    filters: Filters;
    users: IdName[];
    types: Option[];
    events: Option[];
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);
    const [expanded, setExpanded] = useState<number | null>(null);

    return (
        <>
            <PageHeader
                title="Audit log"
                description="Every change to records, every sign-in, and every role or permission change, with who did it and from where."
            />
            {filters.type && filters.id && (
                <div className="mb-4 flex items-center gap-2 text-sm text-slate-600">
                    <History className="size-4" />
                    History of{' '}
                    {types.find((type) => type.value === filters.type)?.label ??
                        filters.type}{' '}
                    #{filters.id}
                    <Link
                        href={index.url()}
                        className="inline-flex items-center gap-1 text-primary hover:underline"
                    >
                        <X className="size-3.5" />
                        Show everything
                    </Link>
                </div>
            )}
            <Card>
                <div className="grid gap-3 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-6">
                    <div className="relative lg:col-span-2">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            className="pl-9"
                            placeholder="Search document no., code or name"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        value={filters.user ?? ''}
                        onChange={(e) =>
                            update(
                                'user',
                                e.target.value ? Number(e.target.value) : null,
                            )
                        }
                    >
                        <option value="">All users</option>
                        {users.map((user) => (
                            <option key={user.id} value={user.id}>
                                {user.name}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={filters.type ?? ''}
                        onChange={(e) => update('type', e.target.value || null)}
                    >
                        <option value="">All records</option>
                        {types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={filters.event ?? ''}
                        onChange={(e) =>
                            update('event', e.target.value || null)
                        }
                    >
                        <option value="">All events</option>
                        {events.map((event) => (
                            <option key={event.value} value={event.value}>
                                {event.label}
                            </option>
                        ))}
                    </Select>
                    <div className="flex gap-2">
                        <Input
                            type="date"
                            aria-label="From"
                            value={filters.from ?? ''}
                            onChange={(e) =>
                                update('from', e.target.value || null)
                            }
                        />
                        <Input
                            type="date"
                            aria-label="To"
                            value={filters.to ?? ''}
                            onChange={(e) =>
                                update('to', e.target.value || null)
                            }
                        />
                    </div>
                </div>
                {logs.data.length === 0 ? (
                    <EmptyState icon={History} title="No matching entries" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH className="w-8" />
                                <TH>When</TH>
                                <TH>User</TH>
                                <TH>Event</TH>
                                <TH>Record</TH>
                                <TH>Changed</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {logs.data.map((log) => {
                                const isOpen = expanded === log.id;
                                const fields = Object.keys(
                                    log.new_values ?? log.old_values ?? {},
                                );

                                return (
                                    <Fragment key={log.id}>
                                        <TR
                                            className="cursor-pointer hover:bg-slate-50"
                                            onClick={() =>
                                                setExpanded(
                                                    isOpen ? null : log.id,
                                                )
                                            }
                                        >
                                            <TD className="text-slate-400">
                                                {isOpen ? (
                                                    <ChevronDown className="size-4" />
                                                ) : (
                                                    <ChevronRight className="size-4" />
                                                )}
                                            </TD>
                                            <TD className="whitespace-nowrap text-slate-600">
                                                {formatDateTime(log.created_at)}
                                            </TD>
                                            <TD>
                                                {log.user ?? (
                                                    <span className="text-slate-400">
                                                        System
                                                    </span>
                                                )}
                                            </TD>
                                            <TD>
                                                <Badge
                                                    tone={
                                                        eventTones[log.event] ??
                                                        'gray'
                                                    }
                                                >
                                                    {log.event_label}
                                                </Badge>
                                            </TD>
                                            <TD>
                                                {log.type ? (
                                                    <>
                                                        <span className="font-medium text-slate-900">
                                                            {log.description}
                                                        </span>
                                                        <p className="text-xs text-slate-500">
                                                            {log.type_label}
                                                            {log.auditable_id !==
                                                                null && (
                                                                <>
                                                                    {' '}
                                                                    <Link
                                                                        href={index.url(
                                                                            {
                                                                                query: {
                                                                                    type: log.type,
                                                                                    id: log.auditable_id,
                                                                                },
                                                                            },
                                                                        )}
                                                                        onClick={(
                                                                            e,
                                                                        ) =>
                                                                            e.stopPropagation()
                                                                        }
                                                                        className="text-primary hover:underline"
                                                                    >
                                                                        #
                                                                        {
                                                                            log.auditable_id
                                                                        }{' '}
                                                                        history
                                                                    </Link>
                                                                </>
                                                            )}
                                                        </p>
                                                    </>
                                                ) : (
                                                    <span className="text-slate-600">
                                                        {log.description}
                                                    </span>
                                                )}
                                            </TD>
                                            <TD className="max-w-72 truncate text-xs text-slate-500">
                                                {fields.join(', ')}
                                            </TD>
                                        </TR>
                                        {isOpen && (
                                            <tr>
                                                <td colSpan={6} className="p-0">
                                                    <Changes log={log} />
                                                </td>
                                            </tr>
                                        )}
                                    </Fragment>
                                );
                            })}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={logs} />
            </Card>
        </>
    );
}
