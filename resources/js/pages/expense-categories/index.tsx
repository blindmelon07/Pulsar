import { useForm } from '@inertiajs/react';
import { Pencil, Plus, Wallet } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { destroy, store, update } from '@/routes/expense-categories';

type Category = {
    id: number;
    name: string;
    report_group: string;
    is_active: boolean;
    expenses_count: number;
};

function CategoryDialog({
    category,
    groups,
    open,
    onClose,
}: {
    category: Category | null;
    groups: string[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: category?.name ?? '',
        report_group: category?.report_group ?? groups[0] ?? '',
        is_active: category?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (category) {
            put(update.url(category.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={category ? 'Edit expense category' : 'New expense category'}
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Name" error={errors.name} required>
                    <Input
                        autoFocus
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="Report group"
                    error={errors.report_group}
                    hint="Expenses are totalled by group in the profit and loss report."
                    required
                >
                    <Select
                        value={data.report_group}
                        onChange={(e) =>
                            setData('report_group', e.target.value)
                        }
                    >
                        {groups.map((group) => (
                            <option key={group} value={group}>
                                {group}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Checkbox
                    id="is_active"
                    label="Active"
                    checked={data.is_active}
                    onChange={(e) => setData('is_active', e.target.checked)}
                />
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function ExpenseCategoriesIndex({
    categories,
    reportGroups,
}: {
    categories: Category[];
    reportGroups: string[];
}) {
    const [editing, setEditing] = useState<Category | null>(null);
    const [open, setOpen] = useState(false);
    const [dialogKey, setDialogKey] = useState(0);

    function openDialog(category: Category | null) {
        setEditing(category);
        setDialogKey((key) => key + 1);
        setOpen(true);
    }

    return (
        <>
            <PageHeader
                title="Expense categories"
                description="What money is spent on, grouped for reporting."
                actions={
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        New category
                    </Button>
                }
            />
            <Card>
                {categories.length === 0 ? (
                    <EmptyState
                        icon={Wallet}
                        title="No expense categories yet"
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Category</TH>
                                <TH>Report group</TH>
                                <TH className="text-right">Expenses</TH>
                                <TH>Status</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {categories.map((category) => (
                                <TR key={category.id}>
                                    <TD className="font-medium text-slate-900">
                                        {category.name}
                                    </TD>
                                    <TD>
                                        <Badge tone="violet">
                                            {category.report_group}
                                        </Badge>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {category.expenses_count}
                                    </TD>
                                    <TD>
                                        <StatusBadge
                                            active={category.is_active}
                                        />
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Edit"
                                                onClick={() =>
                                                    openDialog(category)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroy.url(category.id)}
                                                title={`Delete ${category.name}?`}
                                                message="Categories that have expenses cannot be deleted."
                                            />
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>
            <CategoryDialog
                key={dialogKey}
                category={editing}
                groups={reportGroups}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
