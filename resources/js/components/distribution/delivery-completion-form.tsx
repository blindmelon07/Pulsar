import { useForm } from '@inertiajs/react';
import { Camera, CheckCircle2, XCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import { SignaturePad } from '@/components/distribution/signature-pad';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input, Textarea } from '@/components/ui/input';
import { useGeolocation } from '@/hooks/use-geolocation';
import { formatQuantity } from '@/lib/format';
import { cn } from '@/lib/utils';

export type CompletionItem = {
    id: number;
    name: string;
    unit: string;
    quantity: number;
};

type CompletionForm = {
    failed: boolean;
    failure_reason: string;
    received_by: string;
    items: Record<string, string>;
    signature: string | null;
    photo: File | null;
    latitude: string;
    longitude: string;
    notes: string;
};

/**
 * Proof of delivery: quantities taken, receiver name and signature, optional photo, and the GPS point,
 * or a failed delivery with its reason. The GPS reading is taken when the form is submitted.
 */
export function DeliveryCompletionForm({
    items,
    url,
}: {
    items: CompletionItem[];
    url: string;
}) {
    const { locate, locating } = useGeolocation();
    const form = useForm<CompletionForm>({
        failed: false,
        failure_reason: '',
        received_by: '',
        items: Object.fromEntries(
            items.map((item) => [String(item.id), String(item.quantity)]),
        ),
        signature: null,
        photo: null,
        latitude: '',
        longitude: '',
        notes: '',
    });
    const { data, setData, processing, errors } = form;
    const errorMap = errors as Record<string, string | undefined>;

    async function submit(event: FormEvent) {
        event.preventDefault();
        const point = await locate();

        form.transform((current) => ({
            ...current,
            latitude: point?.latitude ?? '',
            longitude: point?.longitude ?? '',
        }));
        form.post(url, { forceFormData: true, preserveScroll: true });
    }

    return (
        <form
            onSubmit={(event) => void submit(event)}
            className="flex flex-col gap-4"
        >
            <div className="grid grid-cols-2 gap-2">
                <button
                    type="button"
                    onClick={() => setData('failed', false)}
                    className={cn(
                        'flex items-center justify-center gap-2 rounded-lg border-2 p-3 text-sm font-medium',
                        !data.failed
                            ? 'border-emerald-500 bg-emerald-50 text-emerald-800'
                            : 'border-slate-200 text-slate-600',
                    )}
                >
                    <CheckCircle2 className="size-4" />
                    Delivered
                </button>
                <button
                    type="button"
                    onClick={() => setData('failed', true)}
                    className={cn(
                        'flex items-center justify-center gap-2 rounded-lg border-2 p-3 text-sm font-medium',
                        data.failed
                            ? 'border-red-500 bg-red-50 text-red-800'
                            : 'border-slate-200 text-slate-600',
                    )}
                >
                    <XCircle className="size-4" />
                    Could not deliver
                </button>
            </div>

            {data.failed ? (
                <Field label="Why?" error={errorMap.failure_reason} required>
                    <Input
                        value={data.failure_reason}
                        onChange={(e) =>
                            setData('failure_reason', e.target.value)
                        }
                        placeholder="Store closed, refused, wrong address…"
                    />
                </Field>
            ) : (
                <>
                    <div className="flex flex-col divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
                        {items.map((item) => (
                            <label
                                key={item.id}
                                className="flex items-center gap-3 px-3 py-2"
                            >
                                <span className="min-w-0 flex-1 text-sm">
                                    {item.name}
                                    <span className="block text-xs text-slate-500">
                                        of {formatQuantity(item.quantity)}{' '}
                                        {item.unit}
                                    </span>
                                    {errorMap[`items.${item.id}`] && (
                                        <span className="block text-xs text-red-600">
                                            {errorMap[`items.${item.id}`]}
                                        </span>
                                    )}
                                </span>
                                <Input
                                    type="number"
                                    inputMode="decimal"
                                    min="0"
                                    max={item.quantity}
                                    step="any"
                                    className="h-11 w-24 text-center text-base"
                                    value={data.items[String(item.id)]}
                                    onChange={(e) =>
                                        setData('items', {
                                            ...data.items,
                                            [String(item.id)]: e.target.value,
                                        })
                                    }
                                    aria-label={`Delivered quantity of ${item.name}`}
                                />
                            </label>
                        ))}
                    </div>
                    <Field
                        label="Received by"
                        error={errorMap.received_by}
                        required
                    >
                        <Input
                            value={data.received_by}
                            onChange={(e) =>
                                setData('received_by', e.target.value)
                            }
                            placeholder="Name of the person who received"
                            className="h-11 text-base"
                        />
                    </Field>
                    <Field label="Signature" required>
                        <SignaturePad
                            onChange={(signature) =>
                                setData('signature', signature)
                            }
                        />
                    </Field>
                </>
            )}

            <Field label="Photo (optional)" error={errorMap.photo}>
                <label className="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white p-3 text-sm text-slate-600">
                    <Camera className="size-5 text-slate-400" />
                    {data.photo ? data.photo.name : 'Take or choose a photo'}
                    <input
                        type="file"
                        accept="image/*"
                        capture="environment"
                        className="sr-only"
                        onChange={(e) =>
                            setData('photo', e.target.files?.[0] ?? null)
                        }
                    />
                </label>
            </Field>
            <Field label="Notes">
                <Textarea
                    rows={2}
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                />
            </Field>
            {errorMap.delivery && (
                <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">
                    {errorMap.delivery}
                </p>
            )}
            <Button
                type="submit"
                className="h-12 text-base"
                variant={data.failed ? 'danger' : 'primary'}
                disabled={processing || locating}
            >
                {locating
                    ? 'Getting location…'
                    : data.failed
                      ? 'Record failed delivery'
                      : 'Confirm delivery'}
            </Button>
            <p className="text-center text-xs text-slate-500">
                Your location and the time are recorded as proof.
            </p>
        </form>
    );
}
