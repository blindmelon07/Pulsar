import { useForm } from '@inertiajs/react';
import { Map, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { destroy as destroyArea } from '@/routes/areas';
import { destroy, store } from '@/routes/territories';
import { store as storeArea } from '@/routes/territories/areas';

type Territory = {
    id: number;
    name: string;
    description: string | null;
    agents_count: number;
    areas: { id: number; name: string; customers_count: number }[];
};

function AddArea({ territoryId }: { territoryId: number }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeArea.url(territoryId), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    }

    return (
        <form onSubmit={submit} className="flex gap-2">
            <Input
                className="h-9"
                placeholder="New area, e.g. Barangay San Roque"
                value={data.name}
                onChange={(e) => setData('name', e.target.value)}
                aria-invalid={!!errors.name}
            />
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={processing || !data.name}
            >
                <Plus />
                Add
            </Button>
        </form>
    );
}

export default function TerritoriesIndex({
    territories,
}: {
    territories: Territory[];
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        description: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { preserveScroll: true, onSuccess: () => reset() });
    }

    return (
        <>
            <PageHeader
                title="Territories and areas"
                description="Customers belong to an area; agents and routes are assigned to a territory."
            />
            <Card className="mb-6">
                <CardBody>
                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-3 sm:flex-row"
                    >
                        <Input
                            placeholder="Territory name, e.g. North Metro"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            aria-invalid={!!errors.name}
                        />
                        <Input
                            placeholder="Description (optional)"
                            value={data.description}
                            onChange={(e) =>
                                setData('description', e.target.value)
                            }
                        />
                        <Button
                            type="submit"
                            disabled={processing || !data.name}
                        >
                            <Plus />
                            Add territory
                        </Button>
                    </form>
                    {errors.name && (
                        <p className="mt-1 text-xs text-red-600">
                            {errors.name}
                        </p>
                    )}
                </CardBody>
            </Card>

            {territories.length === 0 ? (
                <Card>
                    <EmptyState icon={Map} title="No territories yet" />
                </Card>
            ) : (
                <div className="grid gap-4 lg:grid-cols-2">
                    {territories.map((territory) => (
                        <Card key={territory.id}>
                            <CardHeader
                                title={territory.name}
                                description={`${territory.description ? `${territory.description} · ` : ''}${territory.agents_count} agent(s)`}
                                actions={
                                    <ConfirmDelete
                                        iconOnly
                                        url={destroy.url(territory.id)}
                                        title={`Delete ${territory.name}?`}
                                        message="Its areas are deleted and their customers are left without an area."
                                    />
                                }
                            />
                            <CardBody className="flex flex-col gap-3">
                                <div className="flex flex-wrap gap-2">
                                    {territory.areas.length === 0 && (
                                        <p className="text-sm text-slate-500">
                                            No areas yet.
                                        </p>
                                    )}
                                    {territory.areas.map((area) => (
                                        <span
                                            key={area.id}
                                            className="inline-flex items-center gap-1 rounded-full bg-slate-100 py-1 pr-1 pl-3 text-sm"
                                        >
                                            {area.name}
                                            <span className="text-xs text-slate-500">
                                                ({area.customers_count})
                                            </span>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroyArea.url(area.id)}
                                                title={`Delete area ${area.name}?`}
                                                message="Its customers will have no area."
                                                label="Remove"
                                            />
                                        </span>
                                    ))}
                                </div>
                                <AddArea territoryId={territory.id} />
                            </CardBody>
                        </Card>
                    ))}
                </div>
            )}
        </>
    );
}
