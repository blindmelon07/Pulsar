import { useForm } from '@inertiajs/react';
import { ImageUp, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import type { Company } from '@/components/company';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { update } from '@/routes/settings/company';

type Fields = Omit<Company, 'logo_url'>;

export default function CompanySettings({
    company,
    defaults,
}: {
    company: Company;
    defaults: Record<keyof Fields, string | null>;
}) {
    const { data, setData, post, processing, errors, isDirty } = useForm<
        Record<keyof Fields, string> & {
            logo: File | null;
            remove_logo: boolean;
        }
    >({
        name: company.name ?? '',
        tin: company.tin ?? '',
        rdo: company.rdo ?? '',
        address: company.address ?? '',
        zip: company.zip ?? '',
        phone: company.phone ?? '',
        email: company.email ?? '',
        signatory_name: company.signatory_name ?? '',
        signatory_title: company.signatory_title ?? '',
        logo: null,
        remove_logo: false,
    });
    const [preview, setPreview] = useState<string | null>(company.logo_url);

    function submit(event: FormEvent) {
        event.preventDefault();
        post(update.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () =>
                setData((current) => ({
                    ...current,
                    logo: null,
                    remove_logo: false,
                })),
        });
    }

    function text(field: keyof Fields) {
        return (
            <Input
                value={data[field]}
                placeholder={defaults[field] ?? undefined}
                onChange={(e) => setData(field, e.target.value)}
            />
        );
    }

    return (
        <>
            <PageHeader
                title="Company settings"
                description="Printed on receipts, statements, payslips, BIR Form 2316 and certificates of employment."
            />
            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <div className="grid gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader
                            title="Business"
                            description="As registered with the BIR. A blank field uses the value from the server's .env file."
                        />
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Registered name"
                                error={errors.name}
                                className="sm:col-span-2"
                            >
                                {text('name')}
                            </Field>
                            <Field
                                label="TIN"
                                error={errors.tin}
                                hint="e.g. 123-456-789-000"
                            >
                                {text('tin')}
                            </Field>
                            <Field label="RDO code" error={errors.rdo}>
                                {text('rdo')}
                            </Field>
                            <Field
                                label="Registered address"
                                error={errors.address}
                                className="sm:col-span-2"
                            >
                                {text('address')}
                            </Field>
                            <Field label="ZIP code" error={errors.zip}>
                                {text('zip')}
                            </Field>
                            <Field label="Phone" error={errors.phone}>
                                {text('phone')}
                            </Field>
                            <Field
                                label="Email"
                                error={errors.email}
                                className="sm:col-span-2"
                            >
                                {text('email')}
                            </Field>
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader
                            title="Signatory"
                            description="Signs certificates of employment and BIR Form 2316 for the company."
                        />
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field label="Name" error={errors.signatory_name}>
                                {text('signatory_name')}
                            </Field>
                            <Field
                                label="Position"
                                error={errors.signatory_title}
                            >
                                {text('signatory_title')}
                            </Field>
                        </CardBody>
                    </Card>
                </div>

                <div className="grid content-start gap-6">
                    <Card>
                        <CardHeader
                            title="Logo"
                            description="Shown on printouts. PNG with a transparent background works best; up to 2 MB."
                        />
                        <CardBody className="grid gap-4">
                            <div className="flex h-32 items-center justify-center rounded-lg border border-dashed border-slate-300 bg-slate-50 p-3">
                                {preview ? (
                                    <img
                                        src={preview}
                                        alt="Company logo"
                                        className="max-h-full max-w-full object-contain"
                                    />
                                ) : (
                                    <p className="text-sm text-slate-400">
                                        No logo
                                    </p>
                                )}
                            </div>
                            {errors.logo && (
                                <p className="text-sm text-red-600">
                                    {errors.logo}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                                    <ImageUp className="size-4" />
                                    Choose image
                                    <input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        className="sr-only"
                                        onChange={(e) => {
                                            const file =
                                                e.target.files?.[0] ?? null;
                                            setData((current) => ({
                                                ...current,
                                                logo: file,
                                                remove_logo: false,
                                            }));
                                            setPreview(
                                                file
                                                    ? URL.createObjectURL(file)
                                                    : company.logo_url,
                                            );
                                        }}
                                    />
                                </label>
                                {preview && (
                                    <Button
                                        variant="ghost"
                                        onClick={() => {
                                            setData((current) => ({
                                                ...current,
                                                logo: null,
                                                remove_logo: true,
                                            }));
                                            setPreview(null);
                                        }}
                                    >
                                        <Trash2 />
                                        Remove
                                    </Button>
                                )}
                            </div>
                        </CardBody>
                    </Card>
                    <Button
                        type="submit"
                        disabled={processing || !isDirty}
                        className="w-full"
                    >
                        Save settings
                    </Button>
                </div>
            </form>
        </>
    );
}
