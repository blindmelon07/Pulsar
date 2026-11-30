import type * as Leaflet from 'leaflet';
import { MapPin } from 'lucide-react';
import { useEffect, useRef } from 'react';
import {
    addStreetTiles,
    loadLeaflet,
    numberedIcon,
} from '@/components/maps/leaflet';

export type MapStop = {
    key: string | number;
    label: string;
    latitude: number | null;
    longitude: number | null;
    done?: boolean;
};

type LocatedStop = MapStop & {
    number: number;
    latitude: number;
    longitude: number;
};

const PENDING_COLOR = '#257de0';
const DONE_COLOR = '#059669';

/**
 * Street map of the stops in visiting order: numbered pins (green once visited) joined by a dashed line.
 * Stops without coordinates are listed underneath.
 */
export function StopMap({ stops }: { stops: MapStop[] }) {
    const container = useRef<HTMLDivElement>(null);
    const located = stops
        .map((stop, index) => ({ ...stop, number: index + 1 }))
        .filter(
            (stop): stop is LocatedStop =>
                stop.latitude !== null && stop.longitude !== null,
        );
    const unlocated = stops.filter(
        (stop) => stop.latitude === null || stop.longitude === null,
    );
    const signature = JSON.stringify(
        located.map((stop) => [
            stop.key,
            stop.latitude,
            stop.longitude,
            stop.done,
            stop.label,
        ]),
    );

    useEffect(() => {
        if (!container.current || located.length === 0) {
            return;
        }

        let map: Leaflet.Map | null = null;
        let cancelled = false;

        void loadLeaflet().then((L) => {
            if (cancelled || !container.current) {
                return;
            }

            map = L.map(container.current, { scrollWheelZoom: false });
            addStreetTiles(L, map);

            const points = located.map((stop) =>
                L.latLng(stop.latitude, stop.longitude),
            );

            L.polyline(points, {
                color: PENDING_COLOR,
                weight: 3,
                opacity: 0.6,
                dashArray: '6 6',
            }).addTo(map);

            located.forEach((stop) => {
                L.marker([stop.latitude, stop.longitude], {
                    icon: numberedIcon(
                        L,
                        stop.number,
                        stop.done ? DONE_COLOR : PENDING_COLOR,
                    ),
                    title: `${stop.number}. ${stop.label}`,
                })
                    .bindPopup(
                        `<strong>${stop.number}.</strong> ${escapeHtml(stop.label)}`,
                    )
                    .addTo(map as Leaflet.Map);
            });

            if (points.length === 1) {
                map.setView(points[0], 16);
            } else {
                map.fitBounds(L.latLngBounds(points), { padding: [30, 30] });
            }
        });

        return () => {
            cancelled = true;
            map?.remove();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- `signature` captures every field the map draws
    }, [signature]);

    if (located.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">
                <MapPin className="mb-2 size-6 text-slate-300" />
                No stops have a map location yet. Add one on the customer.
            </div>
        );
    }

    const directionsUrl = `https://www.google.com/maps/dir/${located.map((stop) => `${stop.latitude},${stop.longitude}`).join('/')}`;

    return (
        <div className="flex flex-col gap-2">
            <div
                ref={container}
                className="relative z-0 h-80 w-full overflow-hidden rounded-lg border border-slate-200 bg-slate-100"
                role="region"
                aria-label="Map of stops in visiting order"
            />
            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <span>
                    Numbers show the visiting order. Click a pin for the
                    customer.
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

function escapeHtml(value: string): string {
    return value.replace(
        /[&<>"']/g,
        (character) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[character] ?? character,
    );
}
