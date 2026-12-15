import { Link, router } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { show as showSale } from '@/routes/sales';
import { approve, index, reject } from '@/routes/date-change-requests';
import type { Option, Paginated } from '@/types';

type RequestRow = {
    id: number;
    sale_id: number;
    sale_number: string;
    sale_total: string;
    customer: string | null;
    current_sold_at: string;
    requested_date: string;
    reason: string;
    status: string;
    requested_by: string;
    reviewed_by: string | null;
    review_notes: string | null;
    created_at: string | null;
};

export default function DateChangeRequestsIndex({
    requests,
    status,
    statuses,
}: {
    requests: Paginated<RequestRow>;
    status: string;
    statuses: Option[];
}) {
    function review(id: number, isApproval: boolean) {
        const notes =
            window.prompt(
                isApproval
                    ? 'Approval notes (optional)'
                    : 'Why is this request rejected?',
            ) ?? '';

        if (!isApproval && notes.trim() === '') {
            return;
        }

        router.post(
            isApproval ? approve.url(id) : reject.url(id),
            { review_notes: notes },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <PageHeader
                title="Date change requests"
                description="Approving moves the sale (and its due date) to the new date. Payments and stock keep their real dates."
                actions={
                    <Select
                        className="w-44"
                        value={status}
                        onChange={(e) =>
                            router.get(
                                index.url(),
                                { status: e.target.value },
                                { preserveState: true, replace: true },
                            )
                        }
                    >
                        {statuses.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
                }
            />
            <Card>
                {requests.data.length === 0 ? (
                    <EmptyState
                        icon={CalendarClock}
                        title={
                            status === 'pending'
                                ? 'Nothing waiting for approval'
                                : 'No requests'
                        }
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Sale</TH>
                                <TH>Requested</TH>
                                <TH>Date change</TH>
                                <TH>Reason</TH>
                                <TH className="text-right">Amount</TH>
                                <TH className="w-48" />
                            </tr>
                        </THead>
                        <TBody>
                            {requests.data.map((dateChange) => (
                                <TR key={dateChange.id}>
                                    <TD>
                                        <Link
                                            href={showSale.url(
                                                dateChange.sale_id,
                                            )}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {dateChange.sale_number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {dateChange.customer ?? 'Walk-in'}
                                        </p>
                                    </TD>
                                    <TD className="whitespace-nowrap">
                                        {dateChange.requested_by}
                                        <p className="text-xs text-slate-500">
                                            {formatDateTime(
                                                dateChange.created_at,
                                            )}
                                        </p>
                                    </TD>
                                    <TD className="whitespace-nowrap">
                                        {formatDateTime(
                                            dateChange.current_sold_at,
                                        )}
                                        <p className="font-medium text-slate-900">
                                            → {dateChange.requested_date}
                                        </p>
                                    </TD>
                                    <TD>
                                        {dateChange.reason}
                                        {dateChange.reviewed_by && (
                                            <p className="text-xs text-slate-500">
                                                {dateChange.reviewed_by}
                                                {dateChange.review_notes
                                                    ? `: ${dateChange.review_notes}`
                                                    : ''}
                                            </p>
                                        )}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(dateChange.sale_total)}
                                    </TD>
                                    <TD>
                                        {dateChange.status === 'pending' && (
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        review(
                                                            dateChange.id,
                                                            true,
                                                        )
                                                    }
                                                >
                                                    Approve
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        review(
                                                            dateChange.id,
                                                            false,
                                                        )
                                                    }
                                                >
                                                    Reject
                                                </Button>
                                            </div>
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={requests} />
            </Card>
        </>
    );
}
