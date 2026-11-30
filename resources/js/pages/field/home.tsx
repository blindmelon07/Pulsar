import { Link } from '@inertiajs/react';
import { ChevronRight, HandCoins, ShoppingBag, Truck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { FieldLayout } from '@/layouts/field-layout';
import { formatMoney } from '@/lib/format';
import { vanSale } from '@/routes/field';
import { show as showTrip } from '@/routes/field/trips';

type TripCard = {
    id: number;
    number: string;
    trip_date: string;
    route: string | null;
    vehicle: string | null;
    status: string;
    status_label: string;
    stops_count: number;
    deliveries_count: number;
};

export default function FieldHome({
    agent,
    trips,
    pending,
}: {
    agent: { code: string; name: string; types: string[]; has_van: boolean };
    trips: TripCard[];
    pending: {
        cash: string;
        cheques_total: string;
        cheques_count: number;
        other: string;
        payments_count: number;
    };
}) {
    return (
        <FieldLayout title="My day">
            <div>
                <p className="text-lg font-semibold">
                    Hi, {agent.name.split(' ')[0]}
                </p>
                <p className="text-sm text-slate-500">
                    {agent.code} · {agent.types.join(', ')}
                </p>
            </div>

            <Card className="flex items-center gap-3 p-4">
                <div className="rounded-lg bg-amber-50 p-2.5 text-amber-700">
                    <HandCoins className="size-5" />
                </div>
                <div className="flex-1">
                    <p className="text-sm text-slate-500">Cash to remit</p>
                    <p className="text-xl font-bold tabular-nums">
                        {formatMoney(pending.cash)}
                    </p>
                    {pending.cheques_count > 0 && (
                        <p className="text-xs text-slate-500">
                            plus {pending.cheques_count} cheque(s) ·{' '}
                            {formatMoney(pending.cheques_total)}
                        </p>
                    )}
                </div>
            </Card>

            {agent.has_van && (
                <Link
                    href={vanSale.url()}
                    className="flex items-center gap-3 rounded-xl bg-primary p-4 text-white shadow-sm"
                >
                    <ShoppingBag className="size-6" />
                    <span className="flex-1 font-semibold">Van sale</span>
                    <ChevronRight className="size-5" />
                </Link>
            )}

            <h2 className="mt-2 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                My trips
            </h2>
            {trips.length === 0 ? (
                <Card className="p-6 text-center text-sm text-slate-500">
                    No trips assigned to you today.
                </Card>
            ) : (
                trips.map((trip) => (
                    <Link key={trip.id} href={showTrip.url(trip.id)}>
                        <Card className="flex items-center gap-3 p-4 active:bg-slate-50">
                            <div className="rounded-lg bg-slate-100 p-2.5 text-slate-600">
                                <Truck className="size-5" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="font-semibold">
                                    {trip.route ?? trip.number}
                                </p>
                                <p className="text-sm text-slate-500">
                                    {trip.trip_date} · {trip.stops_count} stops
                                    · {trip.deliveries_count} deliveries
                                    {trip.vehicle && ` · ${trip.vehicle}`}
                                </p>
                            </div>
                            <Badge
                                tone={
                                    trip.status === 'in_progress'
                                        ? 'amber'
                                        : 'gray'
                                }
                            >
                                {trip.status_label}
                            </Badge>
                        </Card>
                    </Link>
                ))
            )}
        </FieldLayout>
    );
}
