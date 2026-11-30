import { Field } from '@/components/ui/field';
import { Input, Select, Textarea } from '@/components/ui/input';
import type { IdName } from '@/types';

export type TripOptions = {
    routes: (IdName & { code: string })[];
    vehicles: { id: number; plate_number: string; name: string }[];
    warehouses: IdName[];
    agents: (IdName & { is_driver: boolean })[];
};

export type TripFormData = {
    route_id: number | '';
    trip_date: string;
    vehicle_id: number | '';
    warehouse_id: number | '';
    driver_id: number | '';
    helper_id: number | '';
    sales_agent_id: number | '';
    notes: string;
};

/**
 * Shared fields for planning a trip (create dialog and the trip page).
 */
export function TripFields({
    data,
    setData,
    errors,
    options,
    showRoute = true,
}: {
    data: TripFormData;
    setData: <K extends keyof TripFormData>(
        key: K,
        value: TripFormData[K],
    ) => void;
    errors: Partial<Record<keyof TripFormData, string>>;
    options: TripOptions;
    showRoute?: boolean;
}) {
    const toId = (value: string): number | '' => (value ? Number(value) : '');

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {showRoute && (
                <Field
                    label="Route"
                    error={errors.route_id}
                    hint="Copies the route's stops onto the trip."
                    className="sm:col-span-2"
                >
                    <Select
                        value={data.route_id}
                        onChange={(e) =>
                            setData('route_id', toId(e.target.value))
                        }
                    >
                        <option value="">No route (deliveries only)</option>
                        {options.routes.map((route) => (
                            <option key={route.id} value={route.id}>
                                {route.code} {route.name}
                            </option>
                        ))}
                    </Select>
                </Field>
            )}
            <Field label="Date" error={errors.trip_date} required>
                <Input
                    type="date"
                    value={data.trip_date}
                    onChange={(e) => setData('trip_date', e.target.value)}
                />
            </Field>
            <Field label="Load from" error={errors.warehouse_id} required>
                <Select
                    value={data.warehouse_id}
                    onChange={(e) =>
                        setData('warehouse_id', toId(e.target.value))
                    }
                >
                    {options.warehouses.map((warehouse) => (
                        <option key={warehouse.id} value={warehouse.id}>
                            {warehouse.name}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field label="Vehicle" error={errors.vehicle_id}>
                <Select
                    value={data.vehicle_id}
                    onChange={(e) =>
                        setData('vehicle_id', toId(e.target.value))
                    }
                >
                    <option value="">None</option>
                    {options.vehicles.map((vehicle) => (
                        <option key={vehicle.id} value={vehicle.id}>
                            {vehicle.plate_number} {vehicle.name}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field label="Driver" error={errors.driver_id}>
                <Select
                    value={data.driver_id}
                    onChange={(e) => setData('driver_id', toId(e.target.value))}
                >
                    <option value="">Not assigned</option>
                    {options.agents
                        .filter((agent) => agent.is_driver)
                        .map((agent) => (
                            <option key={agent.id} value={agent.id}>
                                {agent.name}
                            </option>
                        ))}
                </Select>
            </Field>
            <Field label="Helper" error={errors.helper_id}>
                <Select
                    value={data.helper_id}
                    onChange={(e) => setData('helper_id', toId(e.target.value))}
                >
                    <option value="">None</option>
                    {options.agents.map((agent) => (
                        <option key={agent.id} value={agent.id}>
                            {agent.name}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field
                label="Sales agent / collector"
                error={errors.sales_agent_id}
            >
                <Select
                    value={data.sales_agent_id}
                    onChange={(e) =>
                        setData('sales_agent_id', toId(e.target.value))
                    }
                >
                    <option value="">None</option>
                    {options.agents.map((agent) => (
                        <option key={agent.id} value={agent.id}>
                            {agent.name}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field label="Notes" error={errors.notes} className="sm:col-span-2">
                <Textarea
                    rows={2}
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                />
            </Field>
        </div>
    );
}
