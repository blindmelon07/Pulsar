import { Link, router } from '@inertiajs/react';
import { Ban } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { show as showSale } from '@/routes/sales';
import { approve, index, reject } from '@/routes/void-requests';
import type { Option, Paginated } from '@/types';

type RequestRow = {
    id: number;
    sale_id: number;
    sale_number: string;
    sale_total: string;
    customer: string | null;
    reason: string;
    status: string;
    requested_by: string;
    reviewed_by: string | null;
    review_notes: string | null;
    created_at: string | null;
};

export default function VoidRequestsIndex({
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
                title="Void requests"
                description="Approving a void returns the stock and refunds every payment on the sale."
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
                        icon={Ban}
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
                                <TH>Reason</TH>
                                <TH className="text-right">Amount</TH>
                                <TH className="w-48" />
                            </tr>
                        </THead>
                        <TBody>
                            {requests.data.map((voidRequest) => (
                                <TR key={voidRequest.id}>
                                    <TD>
                                        <Link
                                            href={showSale.url(
                                                voidRequest.sale_id,
                                            )}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {voidRequest.sale_number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {voidRequest.customer ?? 'Walk-in'}
                                        </p>
                                    </TD>
                                    <TD className="whitespace-nowrap">
                                        {voidRequest.requested_by}
                                        <p className="text-xs text-slate-500">
                                            {formatDateTime(
                                                voidRequest.created_at,
                                            )}
                                        </p>
                                    </TD>
                                    <TD>
                                        {voidRequest.reason}
                                        {voidRequest.reviewed_by && (
                                            <p className="text-xs text-slate-500">
                                                {voidRequest.reviewed_by}
                                                {voidRequest.review_notes
                                                    ? `: ${voidRequest.review_notes}`
                                                    : ''}
                                            </p>
                                        )}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(voidRequest.sale_total)}
                                    </TD>
                                    <TD>
                                        {voidRequest.status === 'pending' && (
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="danger"
                                                    onClick={() =>
                                                        review(
                                                            voidRequest.id,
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
                                                            voidRequest.id,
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
