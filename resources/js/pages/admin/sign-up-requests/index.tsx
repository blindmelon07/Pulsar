import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime } from '@/lib/format';
import { approve, destroy } from '@/routes/admin/sign-up-requests';

type SignUpRequest = {
    id: number;
    company_name: string;
    subdomain: string;
    name: string;
    email: string;
    confirmed_at: string | null;
};

type Props = {
    requests: SignUpRequest[];
    manualMode: boolean;
    suggestedPrefix: string;
};

export default function SignUpRequestsIndex({
    requests,
    manualMode,
    suggestedPrefix,
}: Props) {
    const [approving, setApproving] = useState<SignUpRequest | null>(null);

    function reject(request: SignUpRequest) {
        if (
            !window.confirm(
                `Reject the sign-up for ${request.company_name}? The owner will have to sign up again.`,
            )
        ) {
            return;
        }

        router.delete(destroy.url(request.id), { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title="Sign-up requests"
                description="Businesses that confirmed their email and are waiting for a database."
            />

            {!manualMode && (
                <Card className="mb-6 border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    Databases are created automatically on this server
                    (TENANT_DATABASES=automatic), so sign-ups do not wait here.
                    Set TENANT_DATABASES=manual on shared hosting.
                </Card>
            )}

            <Card className="mb-6">
                <CardHeader
                    title="How to approve a request"
                    description="Do this in your hosting control panel (for Hostinger: hPanel, Databases, MySQL Databases)."
                />
                <CardBody>
                    <ol className="list-decimal space-y-1 pl-5 text-sm text-slate-700">
                        <li>
                            Create a new database and user, for example{' '}
                            <code className="rounded bg-slate-100 px-1">
                                {suggestedPrefix}
                                {requests[0]?.subdomain ?? 'subdomain'}
                            </code>
                            . Use a strong password.
                        </li>
                        <li>
                            Click Approve below and enter the full database
                            name, user and password exactly as the panel shows
                            them.
                        </li>
                        <li>
                            Pulsar checks that it can connect and that the
                            database is empty. It then sets up the business and
                            emails the owner.
                        </li>
                    </ol>
                </CardBody>
            </Card>

            <Card>
                <Table>
                    <THead>
                        <TR>
                            <TH>Business</TH>
                            <TH>Owner</TH>
                            <TH>Confirmed</TH>
                            <TH className="text-right">Actions</TH>
                        </TR>
                    </THead>
                    <TBody>
                        {requests.length === 0 && (
                            <TR>
                                <TD colSpan={4} className="text-slate-500">
                                    No sign-ups are waiting.
                                </TD>
                            </TR>
                        )}
                        {requests.map((request) => (
                            <TR key={request.id}>
                                <TD>
                                    <p className="font-medium text-slate-900">
                                        {request.company_name}
                                    </p>
                                    <p className="text-xs text-slate-500">
                                        {request.subdomain}
                                    </p>
                                </TD>
                                <TD>
                                    {request.name}
                                    <p className="text-xs text-slate-500">
                                        {request.email}
                                    </p>
                                </TD>
                                <TD>{formatDateTime(request.confirmed_at)}</TD>
                                <TD className="text-right whitespace-nowrap">
                                    <Button
                                        size="sm"
                                        onClick={() => setApproving(request)}
                                    >
                                        Approve
                                    </Button>{' '}
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => reject(request)}
                                    >
                                        Reject
                                    </Button>
                                </TD>
                            </TR>
                        ))}
                    </TBody>
                </Table>
            </Card>

            {approving && (
                <ApproveDialog
                    request={approving}
                    onClose={() => setApproving(null)}
                />
            )}
        </>
    );
}

function ApproveDialog({
    request,
    onClose,
}: {
    request: SignUpRequest;
    onClose: () => void;
}) {
    const form = useForm({ db_name: '', db_username: '', db_password: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(approve.url(request.id), { preserveScroll: true });
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={`Approve ${request.company_name}`}
            description="Enter the empty database you created for this business."
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field
                    label="Database name"
                    htmlFor="db_name"
                    error={form.errors.db_name}
                    required
                >
                    <Input
                        id="db_name"
                        autoComplete="off"
                        value={form.data.db_name}
                        onChange={(e) =>
                            form.setData('db_name', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Database user"
                    htmlFor="db_username"
                    error={form.errors.db_username}
                    required
                >
                    <Input
                        id="db_username"
                        autoComplete="off"
                        value={form.data.db_username}
                        onChange={(e) =>
                            form.setData('db_username', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Database password"
                    htmlFor="db_password"
                    error={form.errors.db_password}
                    hint="Stored encrypted with the app key."
                    required
                >
                    <Input
                        id="db_password"
                        type="password"
                        autoComplete="new-password"
                        value={form.data.db_password}
                        onChange={(e) =>
                            form.setData('db_password', e.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Setting up the business…'
                            : 'Approve and set up'}
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}
