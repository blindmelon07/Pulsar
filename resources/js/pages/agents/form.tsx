import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { index, store, update } from '@/routes/agents';
import { store as storeTarget } from '@/routes/agents/targets';
import type { IdName } from '@/types';

type EditableAgent = {
    id: number;
    user_id: number;
    code: string;
    is_sales_agent: boolean;
    is_driver: boolean;
    is_collector: boolean;
    territory_id: number | null;
    van_warehouse_id: number | null;
    phone: string | null;
    license_number: string | null;
    commission_rate: string;
    is_active: boolean;
    targets: {
        month: string;
        sales_target: string;
        collection_target: string;
    }[];
};

function TargetForm({ agentId }: { agentId: number }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        month: new Date().toISOString().slice(0, 7),
        sales_target: '',
        collection_target: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeTarget.url(agentId), {
            preserveScroll: true,
            onSuccess: () => reset('sales_target', 'collection_target'),
        });
    }

    return (
        <form
            onSubmit={submit}
            className="grid gap-3 sm:grid-cols-4 sm:items-end"
        >
            <Field label="Month" error={errors.month}>
                <Input
                    type="month"
                    value={data.month}
                    onChange={(e) => setData('month', e.target.value)}
                />
            </Field>
            <Field label="Sales target" error={errors.sales_target}>
                <Input
                    type="number"
                    min="0"
                    step="0.01"
                    value={data.sales_target}
                    onChange={(e) => setData('sales_target', e.target.value)}
                />
            </Field>
            <Field label="Collection target" error={errors.collection_target}>
                <Input
                    type="number"
                    min="0"
                    step="0.01"
                    value={data.collection_target}
                    onChange={(e) =>
                        setData('collection_target', e.target.value)
                    }
                />
            </Field>
            <Button type="submit" variant="outline" disabled={processing}>
                Save target
            </Button>
        </form>
    );
}

export default function AgentForm({
    agent,
    users,
    territories,
    vans,
}: {
    agent: EditableAgent | null;
    users: (IdName & { email: string })[];
    territories: IdName[];
    vans: IdName[];
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        user_id: agent?.user_id ?? users[0]?.id ?? '',
        code: agent?.code ?? '',
        is_sales_agent: agent?.is_sales_agent ?? true,
        is_driver: agent?.is_driver ?? false,
        is_collector: agent?.is_collector ?? true,
        territory_id: agent?.territory_id ?? '',
        van_warehouse_id: agent?.van_warehouse_id ?? '',
        phone: agent?.phone ?? '',
        license_number: agent?.license_number ?? '',
        commission_rate: agent?.commission_rate ?? '0',
        is_active: agent?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (agent) {
            put(update.url(agent.id));
        } else {
            post(store.url());
        }
    }

    return (
        <>
            <PageHeader
                title={agent ? `Edit agent ${agent.code}` : 'New agent'}
                description="Agents sign in with their own user account and use the field app on their phone."
                backHref={index.url()}
            />
            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardBody className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="User account"
                            error={errors.user_id}
                            hint="Give the user the Agent role so they can open the field app."
                            required
                        >
                            <Select
                                value={data.user_id}
                                onChange={(e) =>
                                    setData('user_id', Number(e.target.value))
                                }
                            >
                                {users.map((user) => (
                                    <option key={user.id} value={user.id}>
                                        {user.name} ({user.email})
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Agent code" error={errors.code} required>
                            <Input
                                value={data.code}
                                onChange={(e) =>
                                    setData('code', e.target.value)
                                }
                                placeholder="AG-001"
                            />
                        </Field>
                        <Field label="Territory" error={errors.territory_id}>
                            <Select
                                value={data.territory_id}
                                onChange={(e) =>
                                    setData(
                                        'territory_id',
                                        e.target.value
                                            ? Number(e.target.value)
                                            : '',
                                    )
                                }
                            >
                                <option value="">None</option>
                                {territories.map((territory) => (
                                    <option
                                        key={territory.id}
                                        value={territory.id}
                                    >
                                        {territory.name}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field
                            label="Van (for van sales)"
                            error={errors.van_warehouse_id}
                        >
                            <Select
                                value={data.van_warehouse_id}
                                onChange={(e) =>
                                    setData(
                                        'van_warehouse_id',
                                        e.target.value
                                            ? Number(e.target.value)
                                            : '',
                                    )
                                }
                            >
                                <option value="">None</option>
                                {vans.map((van) => (
                                    <option key={van.id} value={van.id}>
                                        {van.name}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Phone" error={errors.phone}>
                            <Input
                                type="tel"
                                value={data.phone}
                                onChange={(e) =>
                                    setData('phone', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Driver's license no."
                            error={errors.license_number}
                        >
                            <Input
                                value={data.license_number}
                                onChange={(e) =>
                                    setData('license_number', e.target.value)
                                }
                            />
                        </Field>
                    </CardBody>
                </Card>
                <Card className="self-start">
                    <CardBody className="flex flex-col gap-3">
                        <p className="text-sm font-medium text-slate-700">
                            Works as
                        </p>
                        <Checkbox
                            id="is_sales_agent"
                            label="Sales agent"
                            description="Books orders and makes van sales."
                            checked={data.is_sales_agent}
                            onChange={(e) =>
                                setData('is_sales_agent', e.target.checked)
                            }
                        />
                        <Checkbox
                            id="is_driver"
                            label="Driver"
                            description="Can be assigned as a trip's driver."
                            checked={data.is_driver}
                            onChange={(e) =>
                                setData('is_driver', e.target.checked)
                            }
                        />
                        <Checkbox
                            id="is_collector"
                            label="Collector"
                            description="Collects payments from customers."
                            checked={data.is_collector}
                            onChange={(e) =>
                                setData('is_collector', e.target.checked)
                            }
                        />
                        <Field
                            label="Commission (% of collections)"
                            error={errors.commission_rate}
                        >
                            <Input
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                value={data.commission_rate}
                                onChange={(e) =>
                                    setData('commission_rate', e.target.value)
                                }
                            />
                        </Field>
                        <Checkbox
                            id="is_active"
                            label="Active"
                            checked={data.is_active}
                            onChange={(e) =>
                                setData('is_active', e.target.checked)
                            }
                        />
                        <Button type="submit" disabled={processing}>
                            {agent ? 'Save changes' : 'Create agent'}
                        </Button>
                    </CardBody>
                </Card>
            </form>

            {agent && (
                <Card className="mt-6">
                    <CardHeader
                        title="Monthly targets"
                        description="Progress shows on the agents list."
                    />
                    <CardBody className="flex flex-col gap-4">
                        <TargetForm agentId={agent.id} />
                        {agent.targets.length > 0 && (
                            <Table>
                                <THead>
                                    <tr>
                                        <TH>Month</TH>
                                        <TH className="text-right">
                                            Sales target
                                        </TH>
                                        <TH className="text-right">
                                            Collection target
                                        </TH>
                                    </tr>
                                </THead>
                                <TBody>
                                    {agent.targets.map((target) => (
                                        <TR key={target.month}>
                                            <TD>{target.month}</TD>
                                            <TD className="text-right tabular-nums">
                                                {formatMoney(
                                                    target.sales_target,
                                                )}
                                            </TD>
                                            <TD className="text-right tabular-nums">
                                                {formatMoney(
                                                    target.collection_target,
                                                )}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </CardBody>
                </Card>
            )}
        </>
    );
}
