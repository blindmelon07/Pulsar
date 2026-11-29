import { useState } from 'react';

export type GeoPoint = { latitude: string; longitude: string };

/**
 * One-shot GPS reading from the device. Resolves to null if the user declines or there is no fix.
 */
export function useGeolocation() {
    const [locating, setLocating] = useState(false);

    function locate(): Promise<GeoPoint | null> {
        if (typeof navigator === 'undefined' || !navigator.geolocation) {
            return Promise.resolve(null);
        }

        setLocating(true);

        return new Promise((resolve) => {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    setLocating(false);
                    resolve({
                        latitude: position.coords.latitude.toFixed(7),
                        longitude: position.coords.longitude.toFixed(7),
                    });
                },
                () => {
                    setLocating(false);
                    resolve(null);
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 },
            );
        });
    }

    return { locate, locating };
}
