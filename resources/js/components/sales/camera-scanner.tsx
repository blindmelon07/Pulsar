import { Loader2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Dialog } from '@/components/ui/dialog';
import { loadBarcodeReader } from '@/lib/barcode-scanner';

type CameraScannerProps = {
    open: boolean;
    onClose: () => void;
    onDetected: (code: string) => void;
};

const SCAN_INTERVAL_MS = 200;

function cameraErrorMessage(error: unknown): string {
    const name = error instanceof DOMException ? error.name : '';

    if (name === 'NotAllowedError' || name === 'SecurityError') {
        return 'Camera access was blocked. Allow the camera for this site in your browser settings, then try again.';
    }

    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
        return 'No camera was found on this device.';
    }

    if (name === 'NotReadableError') {
        return 'The camera is being used by another app. Close it and try again.';
    }

    return 'The camera scanner could not start. Check your connection and try again.';
}

/**
 * Opens the back camera and reads the first barcode it sees, then closes.
 */
export function CameraScanner({
    open,
    onClose,
    onDetected,
}: CameraScannerProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const onDetectedRef = useRef(onDetected);
    const [starting, setStarting] = useState(true);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        onDetectedRef.current = onDetected;
    }, [onDetected]);

    useEffect(() => {
        if (!open) {
            return;
        }

        let stream: MediaStream | null = null;
        let timer: ReturnType<typeof setTimeout> | null = null;
        let stopped = false;
        let closed = false;

        function stop() {
            stopped = true;

            if (timer) {
                clearTimeout(timer);
            }

            stream?.getTracks().forEach((track) => track.stop());
        }

        async function start() {
            setStarting(true);
            setError(null);

            try {
                const [reader, media] = await Promise.all([
                    loadBarcodeReader(),
                    navigator.mediaDevices.getUserMedia({
                        video: {
                            facingMode: { ideal: 'environment' },
                            width: { ideal: 1280 },
                            height: { ideal: 720 },
                        },
                        audio: false,
                    }),
                ]);

                stream = media;

                if (stopped || !videoRef.current) {
                    stop();

                    return;
                }

                videoRef.current.srcObject = media;
                await videoRef.current.play();
                setStarting(false);

                const scan = async () => {
                    const video = videoRef.current;

                    if (stopped || !video) {
                        return;
                    }

                    if (
                        video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA
                    ) {
                        try {
                            const [barcode] = await reader.detect(video);
                            const code = barcode?.rawValue.trim();

                            if (code && !stopped) {
                                stop();
                                navigator.vibrate?.(80);
                                onDetectedRef.current(code);

                                return;
                            }
                        } catch {
                            // A frame that cannot be read is skipped.
                        }
                    }

                    timer = setTimeout(() => void scan(), SCAN_INTERVAL_MS);
                };

                void scan();
            } catch (startError) {
                stop();

                if (!closed) {
                    setError(cameraErrorMessage(startError));
                    setStarting(false);
                }
            }
        }

        void start();

        return () => {
            closed = true;
            stop();
        };
    }, [open]);

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="Scan a barcode"
            description="Point the back camera at the product's barcode. It is added as soon as it is read."
        >
            {error ? (
                <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">
                    {error}
                </p>
            ) : (
                <div className="relative aspect-video overflow-hidden rounded-lg bg-slate-900">
                    <video
                        ref={videoRef}
                        className="size-full object-cover"
                        playsInline
                        muted
                    />
                    <div className="pointer-events-none absolute inset-x-8 top-1/2 h-0.5 -translate-y-1/2 bg-red-500/80 shadow-[0_0_8px_rgba(239,68,68,0.8)]" />
                    {starting && (
                        <div className="absolute inset-0 flex items-center justify-center gap-2 text-sm text-slate-200">
                            <Loader2 className="size-4 animate-spin" />
                            Starting camera…
                        </div>
                    )}
                </div>
            )}
        </Dialog>
    );
}
