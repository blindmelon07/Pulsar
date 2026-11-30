import type * as Leaflet from 'leaflet';
import 'leaflet/dist/leaflet.css';

/** Manila, used when there is nothing to centre on yet. */
export const DEFAULT_CENTER: [number, number] = [14.5995, 120.9842];

let loading: Promise<typeof Leaflet> | null = null;

/**
 * Loads Leaflet on demand. It touches `window` at import time, so it must never load during SSR.
 */
export function loadLeaflet(): Promise<typeof Leaflet> {
    loading ??= import('leaflet').then((module) => module.default ?? module);

    return loading;
}

/**
 * OpenStreetMap street tiles with the attribution their usage policy requires.
 */
export function addStreetTiles(L: typeof Leaflet, map: Leaflet.Map): void {
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution:
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
}

/**
 * A round numbered pin drawn with CSS, so no marker image assets are needed.
 */
export function numberedIcon(
    L: typeof Leaflet,
    label: string | number,
    color: string,
): Leaflet.DivIcon {
    return L.divIcon({
        className: '',
        html: `<span style="display:flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:9999px;background:${color};color:#fff;font:600 12px/1 system-ui,sans-serif;border:2px solid #fff;box-shadow:0 1px 4px rgba(15,23,42,.35)">${label}</span>`,
        iconSize: [26, 26],
        iconAnchor: [13, 13],
        popupAnchor: [0, -14],
    });
}
