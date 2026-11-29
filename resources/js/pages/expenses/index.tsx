import { useForm } from '@inertiajs/react';
import { Pencil, Plus, Search, Wallet } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney } from '@/lib/format';
import { destroy, index, store, update } from '@/routes/expenses';
import type { Option, Paginated } from '@/types';

type ExpenseRow = {
    id: number;
    number: string;
    expense_category_id: number;
    category: string;
    report_group: string;
    expense_date: string;
    payee: string | null;
    description: string;
    amount: string;
    method: string;
    method_label: string;
    reference: string | null;
    register_session_id: number | null;
    user: string;
};

type CategoryOption = {
    id: number;
    name: string;
    report_group: string;
    is_active: boolean;
};

type Filters = {
    search: string;
    category: number | null;
    group: string | null;
    from: string;
    to: string;
};

function ExpenseDialog({
    expense,
    categories,
    methods,
    hasOpenSession,
    open,
    onClose,
}: {
    expense: ExpenseRow | null;
    categories: CategoryOption[];
    methods: Option[];
    hasOpenSession: boolean;
    open: boolean;
    onClose: () => void;
}) {
    const active = categories.filter(
        (category) =>
            category.is_active || category.id === expense?.expense_category_id,
    );
    const { data, setData, post, put, processing, errors } = useForm({
        expense_category_id:
            expense?.expense_category_id ?? active[0]?.id ?? '',
        expense_date:
            expense?.expense_date ?? new Date().toISOString().slice(0, 10),
        payee: expense?.payee ?? '',
        description: expense?.description ?? '',
        amount: expense?.amount ?? '',
        method: expense?.method ?? 'cash',
        reference: expense?.reference ?? '',
        from_register: false,
    });
    const errorMap = errors as Record<string, string | undefined>;

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (expense) {
            put(update.url(expense.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={expense ? `Edit ${expense.number}` : 'Record expense'}
            className="max-w-xl"
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Category"
                    error={errorMap.expense_category_id}
                    required
                >
                    <Select
                        value={data.expense_category_id}
                        onChange={(e) =>
                            setData(
                                'expense_category_id',
                                Number(e.target.value),
                            )
                        }
                    >
                        {active.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name} ({category.report_group})
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Date" error={errorMap.expense_date} required>
                    <Input
                        type="date"
                        value={data.expense_date}
                        onChange={(e) =>
                            setData('expense_date', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Description"
                    error={errorMap.description}
                    className="sm:col-span-2"
                    required
                >
                    <Input
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                    />
                </Field>
                <Field label="Paid to" error={errorMap.payee}>
                    <Input
                        value={data.payee}
                        onChange={(e) => setData('payee', e.target.value)}
                    />
                </Field>
                <Field label="Amount" error={errorMap.amount} required>
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                    />
                </Field>
                <Field label="Paid by" error={errorMap.method}>
                    <Select
                        value={data.method}
                        onChange={(e) => setData('method', e.target.value)}
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Reference / OR no." error={errorMap.reference}>
                    <Input
                        value={data.reference}
                        onChange={(e) => setData('reference', e.target.value)}
                    />
                </Field>
                {!expense && hasOpenSession && data.method === 'cash' && (
                    <Checkbox
                        id="from_register"
                        className="sm:col-span-2"
                        label="Paid from my register drawer"
                        description="Records a cash-out on your open register session."
                        checked={data.from_register}
                        onChange={(e) =>
                            setData('from_register', e.target.checked)
                        }
                    />
                )}
                {expense?.register_session_id && (
                    <p className="text-xs text-slate-500 sm:col-span-2">
                        Paid from a register drawer. The drawer cash-out is
                        updated with this expense.
                    </p>
                )}
                {errorMap.from_register && (
                    <p className="text-sm text-red-600 sm:col-span-2">
                        {errorMap.from_register}
                    </p>
                )}
                <div className="flex justify-end gap-2 sm:col-span-2">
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

export default function ExpensesIndex({
    expenses,
    totals,
    filters: initialFilters,
    categories,
    reportGroups,
    paymentMethods,
    hasOpenSession,
}: {
    expenses: Paginated<ExpenseRow>;
    totals: { all: number; byGroup: { group: string; total: number }[] };
    filters: Filters;
    categories: CategoryOption[];
    reportGroups: string[];
    paymentMethods: Option[];
    hasOpenSession: boolean;
}) {
    const { filters, update: updateFilter } = useFilters(
        index.url(),
        initialFilters,
    );
    const [editing, setEditing] = useState<ExpenseRow | null>(null);
    const [open, setOpen] = useState(false);
    const [dialogKey, setDialogKey] = useState(0);

    function openDialog(expense: ExpenseRow | null) {
        setEditing(expense);
        setDialogKey((key) => key + 1);
        setOpen(true);
    }

    return (
        <>
            <PageHeader
                title="Expenses"
                description="Operating and miscellaneous spending, by category and report group."
                actions={
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        Record expense
                    </Button>
                }
            />

            <div className="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card className="p-4">
                    <p className="text-sm text-slate-500">Total for period</p>
                    <p className="text-xl font-semibold tabular-nums">
                        {formatMoney(totals.all)}
                    </p>
                </Card>
                {totals.byGroup.slice(0, 3).map((group) => (
                    <Card key={group.group} className="p-4">
                        <p className="text-sm text-slate-500">{group.group}</p>
                        <p className="text-xl font-semibold tabular-nums">
                            {formatMoney(group.total)}
                        </p>
                    </Card>
                ))}
            </div>

            <Card>
                <div className="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-2 xl:grid-cols-5">
                    <div className="relative xl:col-span-2">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Description, payee or number"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                updateFilter('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        value={filters.group ?? ''}
                        onChange={(e) =>
                            updateFilter('group', e.target.value || null)
                        }
                    >
                        <option value="">All report groups</option>
                        {reportGroups.map((group) => (
                            <option key={group} value={group}>
                                {group}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={filters.category ?? ''}
                        onChange={(e) =>
                            updateFilter(
                                'category',
                                e.target.value ? Number(e.target.value) : null,
                            )
                        }
                    >
                        <option value="">All categories</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </Select>
                    <div className="flex gap-2">
                        <Input
                            type="date"
                            aria-label="From date"
                            value={filters.from}
                            onChange={(e) =>
                                updateFilter('from', e.target.value)
                            }
                        />
                        <Input
                            type="date"
                            aria-label="To date"
                            value={filters.to}
                            onChange={(e) => updateFilter('to', e.target.value)}
                        />
                    </div>
                </div>
                {expenses.data.length === 0 ? (
                    <EmptyState
                        icon={Wallet}
                        title="No expenses in this period"
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Date</TH>
                                <TH>Description</TH>
                                <TH>Category</TH>
                                <TH>Paid by</TH>
                                <TH className="text-right">Amount</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {expenses.data.map((expense) => (
                                <TR key={expense.id}>
                                    <TD className="whitespace-nowrap">
                                        {expense.expense_date}
                                        <p className="text-xs text-slate-500">
                                            {expense.number}
                                        </p>
                                    </TD>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {expense.description}
                                        </span>
                                        {expense.payee && (
                                            <p className="text-xs text-slate-500">
                                                {expense.payee}
                                            </p>
                                        )}
                                    </TD>
                                    <TD>
                                        {expense.category}
                                        <p className="text-xs text-slate-500">
                                            {expense.report_group}
                                        </p>
                                    </TD>
                                    <TD>
                                        {expense.method_label}
                                        {expense.register_session_id && (
                                            <Badge
                                                tone="amber"
                                                className="ml-1"
                                            >
                                                Drawer
                                            </Badge>
                                        )}
                                        {expense.reference && (
                                            <p className="text-xs text-slate-500">
                                                {expense.reference}
                                            </p>
                                        )}
                                    </TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(expense.amount)}
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Edit"
                                                onClick={() =>
                                                    openDialog(expense)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroy.url(expense.id)}
                                                title={`Delete ${expense.number}?`}
                                                message="The expense is removed. If it was paid from an open register drawer, the drawer cash-out is removed too."
                                            />
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={expenses} />
            </Card>

            <ExpenseDialog
                key={dialogKey}
                expense={editing}
                categories={categories}
                methods={paymentMethods}
                hasOpenSession={hasOpenSession}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
