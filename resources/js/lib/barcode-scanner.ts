/**
 * Reads barcodes from camera frames. Uses the browser's own BarcodeDetector where it exists (Chrome and Edge on
 * Android, Windows and Mac) and otherwise the `barcode-detector` ponyfill (ZXing in WebAssembly: iPhone, iPad,
 * Firefox). The ponyfill and its .wasm file are only downloaded the first time the camera opens, and the .wasm is
 * served from our own build (not a CDN) so the service worker can keep it for offline use.
 */

export type BarcodeReader = {
    detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
};

type NativeBarcodeDetector = {
    new (options?: { formats: string[] }): BarcodeReader;
    getSupportedFormats: () => Promise<string[]>;
};

const FORMATS = [
    'ean_13',
    'ean_8',
    'upc_a',
    'upc_e',
    'code_128',
    'code_39',
    'code_93',
    'itf',
    'codabar',
    'qr_code',
] as const;

let readerPromise: Promise<BarcodeReader> | null = null;

/**
 * Whether this device has a camera the page may use (needs https, or localhost). Devices are listed without
 * asking for permission; if the list cannot be read, assume a camera so the button still shows.
 */
export async function canScanWithCamera(): Promise<boolean> {
    if (
        typeof navigator === 'undefined' ||
        !window.isSecureContext ||
        typeof navigator.mediaDevices?.getUserMedia !== 'function'
    ) {
        return false;
    }

    try {
        const devices = await navigator.mediaDevices.enumerateDevices();

        return devices.some((device) => device.kind === 'videoinput');
    } catch {
        return true;
    }
}

async function createReader(): Promise<BarcodeReader> {
    const native = (window as { BarcodeDetector?: NativeBarcodeDetector })
        .BarcodeDetector;

    if (native) {
        try {
            const supported = await native.getSupportedFormats();
            const formats = FORMATS.filter((format) =>
                supported.includes(format),
            );

            if (formats.length > 0) {
                return new native({ formats });
            }
        } catch {
            // Fall through to the WebAssembly reader.
        }
    }

    const [{ BarcodeDetector, prepareZXingModule }, { default: wasmUrl }] =
        await Promise.all([
            import('barcode-detector/ponyfill'),
            import('zxing-wasm/reader/zxing_reader.wasm?url'),
        ]);

    prepareZXingModule({
        overrides: {
            locateFile: (path: string, prefix: string) =>
                path.endsWith('.wasm') ? wasmUrl : prefix + path,
        },
    });

    return new BarcodeDetector({ formats: [...FORMATS] });
}

/**
 * The shared reader, created on first use.
 */
export function loadBarcodeReader(): Promise<BarcodeReader> {
    readerPromise ??= createReader().catch((error: unknown) => {
        readerPromise = null;

        throw error;
    });

    return readerPromise;
}
