import { Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    HandCoins,
    MapPin,
    Navigation,
    Package,
    Phone,
    SkipForward,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useGeolocation } from '@/hooks/use-geolocation';
import { FieldLayout } from '@/layouts/field-layout';
import { formatDateTime, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { collect, home } from '@/routes/field';
import { show as showDelivery } from '@/routes/field/deliveries';
import { checkIn } from '@/routes/field/stops';

type Stop = {
    id: number;
    sequence: number;
    customer_id: number;
    customer: string;
    address: string | null;
    phone: string | null;
    latitude: string | null;
    longitude: string | null;
    status: string;
    status_label: string;
    checked_in_at: string | null;
    balance: number;
    deliveries: {
        id: number;
        number: string;
        status: string;
        status_label: string;
        is_open: boolean;
        items_count: number;
    }[];
};

export default function FieldTrip({
    trip,
    stops,
}: {
    trip: {
        id: number;
        number: string;
        status: string;
        status_label: string;
        vehicle: string | null;
        is_on_road: boolean;
    };
    stops: Stop[];
}) {
    const { locate, locating } = useGeolocation();
    const done = stops.filter((stop) => stop.status !== 'pending').length;

    async function arrive(stop: Stop) {
        const point = await locate();
        router.post(
            checkIn.url(stop.id),
            {
                latitude: point?.latitude ?? null,
                longitude: point?.longitude ?? null,
            },
            { preserveScroll: true },
        );
    }

    function skip(stop: Stop) {
        const reason = window.prompt(
            `Why skip ${stop.customer}?`,
            'Store closed',
        );

        if (reason) {
            router.post(
                checkIn.url(stop.id),
                { skip_reason: reason },
                { preserveScroll: true },
            );
        }
    }

    return (
        <FieldLayout title={trip.number} backHref={home.url()}>
            <Card className="p-4">
                <div className="flex items-center justify-between">
                    <div>
                        <p className="font-semibold">
                            {done} of {stops.length} stops done
                        </p>
                        <p className="text-sm text-slate-500">
                            {trip.vehicle ?? 'No vehicle'}
                        </p>
                    </div>
                    <Badge tone={trip.is_on_road ? 'amber' : 'gray'}>
                        {trip.status_label}
                    </Badge>
                </div>
                <div className="mt-3 h-2 rounded-full bg-slate-100">
                    <div
                        className="h-2 rounded-full bg-emerald-500"
                        style={{
                            width: `${stops.length ? (done / stops.length) * 100 : 0}%`,
                        }}
                    />
                </div>
                {!trip.is_on_road && (
                    <p className="mt-3 text-sm text-amber-700">
                        The office starts the trip when the vehicle leaves.
                        Check-ins and deliveries open then.
                    </p>
                )}
            </Card>

            {stops.map((stop) => (
                <Card
                    key={stop.id}
                    className={cn(
                        'p-4',
                        stop.status !== 'pending' && 'opacity-80',
                    )}
                >
                    <div className="flex items-start gap-3">
                        <span
                            className={cn(
                                'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                stop.status === 'visited'
                                    ? 'bg-emerald-600 text-white'
                                    : stop.status === 'skipped'
                                      ? 'bg-red-100 text-red-700'
                                      : 'bg-primary text-white',
                            )}
                        >
                            {stop.sequence}
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold">{stop.customer}</p>
                            {stop.address && (
                                <p className="text-sm text-slate-500">
                                    {stop.address}
                                </p>
                            )}
                            {stop.checked_in_at && (
                                <p className="text-xs text-emerald-700">
                                    Checked in{' '}
                                    {formatDateTime(stop.checked_in_at)}
                                </p>
                            )}
                            {stop.status === 'skipped' && (
                                <p className="text-xs text-red-700">Skipped</p>
                            )}
                            {stop.balance > 0 && (
                                <p className="text-sm font-medium text-amber-700">
                                    Owes {formatMoney(stop.balance)}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="mt-3 flex flex-wrap gap-2">
                        {stop.latitude && (
                            <a
                                href={`https://www.google.com/maps/dir/?api=1&destination=${stop.latitude},${stop.longitude}`}
                                target="_blank"
                                rel="noreferrer"
                                className={buttonClasses('outline', 'sm')}
                            >
                                <Navigation />
                                Directions
                            </a>
                        )}
                        {stop.phone && (
                            <a
                                href={`tel:${stop.phone}`}
                                className={buttonClasses('outline', 'sm')}
                            >
                                <Phone />
                                Call
                            </a>
                        )}
                        {trip.is_on_road && stop.status === 'pending' && (
                            <>
                                <Button
                                    size="sm"
                                    onClick={() => void arrive(stop)}
                                    disabled={locating}
                                >
                                    <MapPin />
                                    {locating ? 'Locating…' : "I'm here"}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => skip(stop)}
                                >
                                    <SkipForward />
                                    Skip
                                </Button>
                            </>
                        )}
                        {stop.balance > 0 && (
                            <Link
                                href={collect.url(stop.customer_id, {
                                    query: { trip: trip.id },
                                })}
                                className={buttonClasses('secondary', 'sm')}
                            >
                                <HandCoins />
                                Collect
                            </Link>
                        )}
                    </div>

                    {stop.deliveries.length > 0 && (
                        <div className="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-3">
                            {stop.deliveries.map((delivery) => (
                                <Link
                                    key={delivery.id}
                                    href={showDelivery.url(delivery.id)}
                                    className="flex items-center gap-3 rounded-lg bg-slate-50 p-3 active:bg-slate-100"
                                >
                                    {delivery.is_open ? (
                                        <Package className="size-5 text-primary" />
                                    ) : (
                                        <CheckCircle2 className="size-5 text-emerald-600" />
                                    )}
                                    <span className="flex-1 text-sm">
                                        <span className="font-medium">
                                            {delivery.number}
                                        </span>{' '}
                                        · {delivery.items_count} item(s)
                                    </span>
                                    <Badge
                                        tone={
                                            delivery.is_open
                                                ? 'blue'
                                                : delivery.status ===
                                                    'delivered'
                                                  ? 'green'
                                                  : 'red'
                                        }
                                    >
                                        {delivery.is_open
                                            ? 'Deliver'
                                            : delivery.status_label}
                                    </Badge>
                                </Link>
                            ))}
                        </div>
                    )}
                </Card>
            ))}
        </FieldLayout>
    );
}
