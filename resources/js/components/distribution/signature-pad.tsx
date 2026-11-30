import { Eraser } from 'lucide-react';
import type { PointerEvent } from 'react';
import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';

/**
 * Finger or mouse signature capture. Reports a PNG data URL, or null when cleared.
 */
export function SignaturePad({
    onChange,
}: {
    onChange: (dataUrl: string | null) => void;
}) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);
    const hasInk = useRef(false);

    useEffect(() => {
        const canvas = canvasRef.current;

        if (!canvas) {
            return;
        }

        const ratio = window.devicePixelRatio || 1;
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        const context = canvas.getContext('2d');
        context?.scale(ratio, ratio);

        if (context) {
            context.lineWidth = 2.2;
            context.lineCap = 'round';
            context.lineJoin = 'round';
            context.strokeStyle = '#0f172a';
        }
    }, []);

    function position(event: PointerEvent<HTMLCanvasElement>) {
        const rect = event.currentTarget.getBoundingClientRect();

        return { x: event.clientX - rect.left, y: event.clientY - rect.top };
    }

    function start(event: PointerEvent<HTMLCanvasElement>) {
        const context = canvasRef.current?.getContext('2d');

        if (!context) {
            return;
        }

        event.currentTarget.setPointerCapture(event.pointerId);
        drawing.current = true;
        const { x, y } = position(event);
        context.beginPath();
        context.moveTo(x, y);
    }

    function move(event: PointerEvent<HTMLCanvasElement>) {
        const context = canvasRef.current?.getContext('2d');

        if (!drawing.current || !context) {
            return;
        }

        const { x, y } = position(event);
        context.lineTo(x, y);
        context.stroke();
        hasInk.current = true;
    }

    function end() {
        if (!drawing.current) {
            return;
        }

        drawing.current = false;

        if (hasInk.current && canvasRef.current) {
            onChange(canvasRef.current.toDataURL('image/png'));
        }
    }

    function clear() {
        const canvas = canvasRef.current;
        canvas?.getContext('2d')?.clearRect(0, 0, canvas.width, canvas.height);
        hasInk.current = false;
        onChange(null);
    }

    return (
        <div className="flex flex-col gap-2">
            <canvas
                ref={canvasRef}
                className="h-40 w-full touch-none rounded-lg border-2 border-dashed border-slate-300 bg-white"
                onPointerDown={start}
                onPointerMove={move}
                onPointerUp={end}
                onPointerLeave={end}
                aria-label="Signature area"
            />
            <Button
                variant="ghost"
                size="sm"
                className="self-end"
                onClick={clear}
            >
                <Eraser />
                Clear signature
            </Button>
        </div>
    );
}
