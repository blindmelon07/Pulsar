import type * as Leaflet from 'leaflet';
import { useEffect, useRef } from 'react';
import {
    addStreetTiles,
    DEFAULT_CENTER,
    loadLeaflet,
    numberedIcon,
} from '@/components/maps/leaflet';

type Props = {
    latitude: string;
    longitude: string;
    onChange: (latitude: string, longitude: string) => void;
};

function parse(latitude: string, longitude: string): [number, number] | null {
    const lat = Number.parseFloat(latitude);
    const lng = Number.parseFloat(longitude);

    return Number.isFinite(lat) &&
        Number.isFinite(lng) &&
        Math.abs(lat) <= 90 &&
        Math.abs(lng) <= 180
        ? [lat, lng]
        : null;
}

/**
 * Click the map (or drag the pin) to set a location. Typing coordinates moves the pin.
 */
export function LocationPicker({ latitude, longitude, onChange }: Props) {
    const container = useRef<HTMLDivElement>(null);
    const mapRef = useRef<Leaflet.Map | null>(null);
    const markerRef = useRef<Leaflet.Marker | null>(null);
    const leafletRef = useRef<typeof Leaflet | null>(null);
    const onChangeRef = useRef(onChange);

    useEffect(() => {
        onChangeRef.current = onChange;
    }, [onChange]);

    function place(
        L: typeof Leaflet,
        map: Leaflet.Map,
        position: [number, number],
    ) {
        if (markerRef.current) {
            markerRef.current.setLatLng(position);

            return;
        }

        markerRef.current = L.marker(position, {
            draggable: true,
            icon: numberedIcon(L, '•', '#257de0'),
            title: 'Customer location',
        })
            .on('dragend', (event) => {
                const point = (event.target as Leaflet.Marker).getLatLng();
                onChangeRef.current(point.lat.toFixed(7), point.lng.toFixed(7));
            })
            .addTo(map);
    }

    useEffect(() => {
        let cancelled = false;

        void loadLeaflet().then((L) => {
            if (cancelled || !container.current) {
                return;
            }

            const initial = parse(latitude, longitude);
            const map = L.map(container.current).setView(
                initial ?? DEFAULT_CENTER,
                initial ? 17 : 11,
            );
            addStreetTiles(L, map);
            map.on('click', (event: Leaflet.LeafletMouseEvent) => {
                place(L, map, [event.latlng.lat, event.latlng.lng]);
                onChangeRef.current(
                    event.latlng.lat.toFixed(7),
                    event.latlng.lng.toFixed(7),
                );
            });

            if (initial) {
                place(L, map, initial);
            }

            leafletRef.current = L;
            mapRef.current = map;
        });

        return () => {
            cancelled = true;
            mapRef.current?.remove();
            mapRef.current = null;
            markerRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- the map is created once; the effect below follows the inputs
    }, []);

    useEffect(() => {
        const L = leafletRef.current;
        const map = mapRef.current;
        const position = parse(latitude, longitude);

        if (!L || !map || !position) {
            return;
        }

        const moved =
            !markerRef.current ||
            !markerRef.current.getLatLng().equals(position, 1e-7);
        place(L, map, position);

        if (moved && !map.getBounds().contains(position)) {
            map.setView(position, Math.max(map.getZoom(), 16));
        }
    }, [latitude, longitude]);

    return (
        <div className="flex flex-col gap-1.5">
            <div
                ref={container}
                className="relative z-0 h-64 w-full overflow-hidden rounded-lg border border-slate-200 bg-slate-100"
                role="region"
                aria-label="Pick the customer location on the map"
            />
            <p className="text-xs text-slate-500">
                Click the map or drag the pin to set the location.
            </p>
        </div>
    );
}
