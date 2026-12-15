import { Link, useForm } from '@inertiajs/react';
import { Download, FileUp } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { show, store, template } from '@/routes/imports';

type Column = {
    name: string;
    required: boolean;
    example: string;
    help: string;
};

type Props = {
    type: string;
    label: string;
    columns: Column[];
    types: { value: string; label: string }[];
    warehouses: { id: number; code: string; name: string }[];
    indexUrl: string;
};

export default function ImportShow({
    type,
    label,
    columns,
    types,
    warehouses,
    indexUrl,
}: Props) {
    const form = useForm<{
        file: File | null;
        update_existing: boolean;
        warehouse_id: string;
    }>({
        file: null,
        update_existing: true,
        warehouse_id: String(warehouses[0]?.id ?? ''),
    });

    const rowErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('rows.'))
        .sort(([a], [b]) => Number(a.split('.')[1]) - Number(b.split('.')[1]))
        .map(([, message]) => message);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(store.url(type), { forceFormData: true });
    }

    return (
        <>
            <PageHeader
                title={`Import ${label.toLowerCase()}`}
                description="Add or update many records at once from a spreadsheet."
                backHref={indexUrl}
            />

            {types.length > 1 && (
                <div className="mb-6 flex gap-1 border-b border-slate-200">
                    {types.map((candidate) => (
                        <Link
                            key={candidate.value}
                            href={show.url(candidate.value)}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm',
                                candidate.value === type
                                    ? 'border-primary font-medium text-primary'
                                    : 'border-transparent text-slate-500 hover:text-slate-800',
                            )}
                        >
                            {candidate.label}
                        </Link>
                    ))}
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-5">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader
                            title="1. Fill in the template"
                            description="Keep the first line (column names). Extra columns are ignored."
                        />
                        <CardBody className="flex flex-col gap-3 text-sm text-slate-600">
                            <a
                                href={template.url(type)}
                                className="inline-flex w-fit items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <Download className="size-4" />
                                Download template
                            </a>
                            <p>
                                In Excel or Google Sheets, save it as{' '}
                                <strong>CSV UTF-8</strong>. Up to 5,000 rows per
                                file.
                            </p>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="2. Upload it"
                            description="The whole file is checked first. If any line has a problem, nothing is imported."
                        />
                        <form onSubmit={submit}>
                            <CardBody className="flex flex-col gap-4">
                                <Field
                                    label="CSV file"
                                    htmlFor="file"
                                    error={form.errors.file}
                                    required
                                >
                                    <input
                                        id="file"
                                        type="file"
                                        accept=".csv,text/csv"
                                        onChange={(e) =>
                                            form.setData(
                                                'file',
                                                e.target.files?.[0] ?? null,
                                            )
                                        }
                                        className="text-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-200"
                                    />
                                </Field>
                                {type === 'products' && (
                                    <Field
                                        label="Warehouse for opening stock"
                                        htmlFor="warehouse_id"
                                        error={form.errors.warehouse_id}
                                        hint="Used only for new products with an opening_stock value."
                                    >
                                        <Select
                                            id="warehouse_id"
                                            value={form.data.warehouse_id}
                                            onChange={(e) =>
                                                form.setData(
                                                    'warehouse_id',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {warehouses.map((warehouse) => (
                                                <option
                                                    key={warehouse.id}
                                                    value={warehouse.id}
                                                >
                                                    {warehouse.code} ·{' '}
                                                    {warehouse.name}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                )}
                                <Checkbox
                                    id="update_existing"
                                    label="Update records that already exist"
                                    description={
                                        type === 'products'
                                            ? 'Matched by SKU. Turn off to only add new products.'
                                            : 'Matched by code, or by name when the code is blank. Turn off to only add new ones.'
                                    }
                                    checked={form.data.update_existing}
                                    onChange={(e) =>
                                        form.setData(
                                            'update_existing',
                                            e.target.checked,
                                        )
                                    }
                                />
                                <Button
                                    type="submit"
                                    disabled={
                                        !form.data.file || form.processing
                                    }
                                >
                                    <FileUp />
                                    {form.processing
                                        ? 'Importing…'
                                        : `Import ${label.toLowerCase()}`}
                                </Button>
                                {rowErrors.length > 0 && (
                                    <ul className="max-h-72 list-disc space-y-1 overflow-y-auto rounded-lg bg-red-50 py-3 pr-3 pl-8 text-sm text-red-700">
                                        {rowErrors.map((error) => (
                                            <li key={error}>{error}</li>
                                        ))}
                                    </ul>
                                )}
                            </CardBody>
                        </form>
                    </Card>
                </div>

                <Card className="lg:col-span-3">
                    <CardHeader
                        title="Columns"
                        description="Column names are not case-sensitive. Money can include commas or ₱."
                    />
                    <Table>
                        <THead>
                            <TR>
                                <TH>Column</TH>
                                <TH>Example</TH>
                                <TH>Notes</TH>
                            </TR>
                        </THead>
                        <TBody>
                            {columns.map((column) => (
                                <TR key={column.name}>
                                    <TD className="font-mono text-xs">
                                        {column.name}
                                        {column.required && (
                                            <Badge tone="blue" className="ml-2">
                                                required
                                            </Badge>
                                        )}
                                    </TD>
                                    <TD className="text-slate-500">
                                        {column.example || '—'}
                                    </TD>
                                    <TD className="text-sm whitespace-normal text-slate-600">
                                        {column.help}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                </Card>
            </div>
        </>
    );
}
