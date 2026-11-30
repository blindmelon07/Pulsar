import { MapPin } from 'lucide-react';

export type MapStop = {
    key: string | number;
    label: string;
    latitude: number | null;
    longitude: number | null;
    done?: boolean;
};

/**
 * A lightweight schematic of the stops in order (no map tiles): numbered pins at their GPS positions,
 * joined in visiting order. Stops without coordinates are listed underneath.
 */
export function StopMap({ stops }: { stops: MapStop[] }) {
    const located = stops
        .map((stop, index) => ({ ...stop, number: index + 1 }))
        .filter(
            (stop) => stop.latitude !== null && stop.longitude !== null,
        ) as (MapStop & {
        number: number;
        latitude: number;
        longitude: number;
    })[];
    const unlocated = stops.filter(
        (stop) => stop.latitude === null || stop.longitude === null,
    );

    if (located.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">
                <MapPin className="mb-2 size-6 text-slate-300" />
                No stops have a map location yet. Add latitude and longitude on
                the customer.
            </div>
        );
    }

    const width = 600;
    const height = 360;
    const padding = 30;
    const lats = located.map((stop) => stop.latitude);
    const lngs = located.map((stop) => stop.longitude);
    const [minLat, maxLat] = [Math.min(...lats), Math.max(...lats)];
    const [minLng, maxLng] = [Math.min(...lngs), Math.max(...lngs)];
    const span = Math.max(maxLat - minLat, maxLng - minLng, 0.002);
    const scale = Math.min(
        (width - padding * 2) / span,
        (height - padding * 2) / span,
    );
    const project = (stop: { latitude: number; longitude: number }) => ({
        x:
            padding +
            (stop.longitude - minLng) * scale +
            (width - padding * 2 - (maxLng - minLng) * scale) / 2,
        y:
            height -
            padding -
            (stop.latitude - minLat) * scale -
            (height - padding * 2 - (maxLat - minLat) * scale) / 2,
    });
    const points = located.map((stop) => ({ ...stop, ...project(stop) }));
    const directionsUrl = `https://www.google.com/maps/dir/${located.map((stop) => `${stop.latitude},${stop.longitude}`).join('/')}`;

    return (
        <div className="flex flex-col gap-2">
            <svg
                viewBox={`0 0 ${width} ${height}`}
                className="w-full rounded-lg border border-slate-200 bg-slate-50"
                role="img"
                aria-label="Stops in visiting order"
            >
                <polyline
                    points={points
                        .map((point) => `${point.x},${point.y}`)
                        .join(' ')}
                    fill="none"
                    className="stroke-primary/50"
                    strokeWidth={2}
                    strokeDasharray="6 4"
                />
                {points.map((point) => (
                    <g key={point.key}>
                        <circle
                            cx={point.x}
                            cy={point.y}
                            r={11}
                            className={
                                point.done ? 'fill-emerald-600' : 'fill-primary'
                            }
                        />
                        <text
                            x={point.x}
                            y={point.y + 4}
                            textAnchor="middle"
                            className="fill-white text-[11px] font-semibold"
                        >
                            {point.number}
                        </text>
                        <title>{`${point.number}. ${point.label}`}</title>
                    </g>
                ))}
            </svg>
            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <span>
                    Schematic positions from customer GPS, not to road scale.
                </span>
                <a
                    href={directionsUrl}
                    target="_blank"
                    rel="noreferrer"
                    className="font-medium text-primary hover:underline"
                >
                    Open directions in Google Maps
                </a>
            </div>
            {unlocated.length > 0 && (
                <p className="text-xs text-amber-700">
                    No location yet:{' '}
                    {unlocated.map((stop) => stop.label).join(', ')}
                </p>
            )}
        </div>
    );
}
