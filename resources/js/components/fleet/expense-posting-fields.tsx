import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import type { IdName, Option } from '@/types';

export type ExpensePosting = {
    post_expense: boolean;
    expense_category_id: string;
    method: string;
    reference: string;
};

export const emptyExpensePosting: ExpensePosting = {
    post_expense: true,
    expense_category_id: '',
    method: 'cash',
    reference: '',
};

/**
 * "Also record as an expense" toggle with the expense category, payment method and reference.
 */
export function ExpensePostingFields({
    data,
    errors,
    onChange,
    categories,
    methods,
}: {
    data: ExpensePosting;
    errors: Partial<Record<keyof ExpensePosting, string>>;
    onChange: <K extends keyof ExpensePosting>(
        key: K,
        value: ExpensePosting[K],
    ) => void;
    categories: IdName[];
    methods: Option[];
}) {
    return (
        <div className="grid gap-4 rounded-lg border border-slate-200 bg-slate-50/60 p-4 sm:col-span-2 sm:grid-cols-3">
            <Checkbox
                id="post_expense"
                label="Record as an expense"
                description="So the cost shows on the expenses list and the P&L."
                className="sm:col-span-3"
                checked={data.post_expense}
                onChange={(e) => onChange('post_expense', e.target.checked)}
            />
            {data.post_expense && (
                <>
                    <Field
                        label="Expense category"
                        error={errors.expense_category_id}
                        required
                    >
                        <Select
                            value={data.expense_category_id}
                            onChange={(e) =>
                                onChange('expense_category_id', e.target.value)
                            }
                        >
                            <option value="">Choose…</option>
                            {categories.map((category) => (
                                <option key={category.id} value={category.id}>
                                    {category.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Paid by" error={errors.method} required>
                        <Select
                            value={data.method}
                            onChange={(e) => onChange('method', e.target.value)}
                        >
                            {methods.map((method) => (
                                <option key={method.value} value={method.value}>
                                    {method.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Reference / OR no." error={errors.reference}>
                        <Input
                            value={data.reference}
                            onChange={(e) =>
                                onChange('reference', e.target.value)
                            }
                        />
                    </Field>
                </>
            )}
        </div>
    );
}
