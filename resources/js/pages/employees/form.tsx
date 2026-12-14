import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index, store, update } from '@/routes/employees';
import type { IdName, Option } from '@/types';

type EditableEmployee = {
    id: number;
    user_id: number | null;
    code: string;
    first_name: string;
    last_name: string;
    position: string | null;
    department: string | null;
    employment_type: string;
    hired_on: string;
    separated_on: string | null;
    pay_basis: string;
    rate: string;
    shift_start: string;
    shift_end: string;
    rest_days: number[];
    vacation_leave_days: string;
    sick_leave_days: string;
    has_government_deductions: boolean;
    tin: string | null;
    sss_number: string | null;
    philhealth_number: string | null;
    pagibig_number: string | null;
    phone: string | null;
    address: string | null;
    is_active: boolean;
};

const weekdays = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];

export default function EmployeeForm({
    employee,
    users,
    employmentTypes,
    payBases,
    daysPerMonth,
}: {
    employee: EditableEmployee | null;
    users: (IdName & { email: string })[];
    employmentTypes: Option[];
    payBases: Option[];
    daysPerMonth: number;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        user_id: employee?.user_id ? String(employee.user_id) : '',
        code: employee?.code ?? '',
        first_name: employee?.first_name ?? '',
        last_name: employee?.last_name ?? '',
        position: employee?.position ?? '',
        department: employee?.department ?? '',
        employment_type: employee?.employment_type ?? 'regular',
        hired_on: employee?.hired_on ?? new Date().toISOString().slice(0, 10),
        separated_on: employee?.separated_on ?? '',
        pay_basis: employee?.pay_basis ?? 'daily',
        rate: employee?.rate ?? '',
        shift_start: employee?.shift_start ?? '08:00',
        shift_end: employee?.shift_end ?? '17:00',
        rest_days: employee?.rest_days ?? [7],
        vacation_leave_days: employee?.vacation_leave_days ?? '5',
        sick_leave_days: employee?.sick_leave_days ?? '5',
        has_government_deductions: employee?.has_government_deductions ?? true,
        tin: employee?.tin ?? '',
        sss_number: employee?.sss_number ?? '',
        philhealth_number: employee?.philhealth_number ?? '',
        pagibig_number: employee?.pagibig_number ?? '',
        phone: employee?.phone ?? '',
        address: employee?.address ?? '',
        is_active: employee?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (employee) {
            put(update.url(employee.id));
        } else {
            post(store.url());
        }
    }

    function toggleRestDay(day: number) {
        setData(
            'rest_days',
            data.rest_days.includes(day)
                ? data.rest_days.filter((value) => value !== day)
                : [...data.rest_days, day].sort((a, b) => a - b),
        );
    }

    const rate = Number(data.rate || 0);
    const equivalent =
        data.pay_basis === 'daily'
            ? `≈ ${formatMoney(rate * daysPerMonth)} a month (${daysPerMonth} days)`
            : `≈ ${formatMoney(rate / daysPerMonth)} a day (${daysPerMonth} days)`;

    const text = (
        key:
            | 'tin'
            | 'sss_number'
            | 'philhealth_number'
            | 'pagibig_number'
            | 'phone'
            | 'address'
            | 'position'
            | 'department',
        label: string,
    ) => (
        <Field label={label} error={errors[key]}>
            <Input
                value={data[key]}
                onChange={(e) => setData(key, e.target.value)}
            />
        </Field>
    );

    return (
        <>
            <PageHeader
                title={
                    employee
                        ? `Edit ${employee.first_name} ${employee.last_name}`
                        : 'New employee'
                }
                backHref={index.url()}
            />
            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <div className="grid gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader title="Personal and job" />
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="First name"
                                error={errors.first_name}
                                required
                            >
                                <Input
                                    value={data.first_name}
                                    onChange={(e) =>
                                        setData('first_name', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Last name"
                                error={errors.last_name}
                                required
                            >
                                <Input
                                    value={data.last_name}
                                    onChange={(e) =>
                                        setData('last_name', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Employee code"
                                error={errors.code}
                                hint="Leave blank to number it automatically."
                            >
                                <Input
                                    value={data.code}
                                    onChange={(e) =>
                                        setData('code', e.target.value)
                                    }
                                    placeholder="EMP-00001"
                                />
                            </Field>
                            <Field
                                label="Employment type"
                                error={errors.employment_type}
                            >
                                <Select
                                    value={data.employment_type}
                                    onChange={(e) =>
                                        setData(
                                            'employment_type',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {employmentTypes.map((type) => (
                                        <option
                                            key={type.value}
                                            value={type.value}
                                        >
                                            {type.label}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            {text('position', 'Position')}
                            {text('department', 'Department')}
                            <Field
                                label="Hired on"
                                error={errors.hired_on}
                                required
                            >
                                <Input
                                    type="date"
                                    value={data.hired_on}
                                    onChange={(e) =>
                                        setData('hired_on', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Separated on"
                                error={errors.separated_on}
                                hint="Last day on the payroll, if they have left."
                            >
                                <Input
                                    type="date"
                                    value={data.separated_on}
                                    onChange={(e) =>
                                        setData('separated_on', e.target.value)
                                    }
                                />
                            </Field>
                            {text('phone', 'Phone')}
                            {text('address', 'Address')}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Pay and schedule"
                            description="Late, undertime and absences are measured against this shift."
                        />
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field label="Pay basis" error={errors.pay_basis}>
                                <Select
                                    value={data.pay_basis}
                                    onChange={(e) =>
                                        setData('pay_basis', e.target.value)
                                    }
                                >
                                    {payBases.map((basis) => (
                                        <option
                                            key={basis.value}
                                            value={basis.value}
                                        >
                                            {basis.label}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                label={
                                    data.pay_basis === 'daily'
                                        ? 'Daily rate'
                                        : 'Monthly salary'
                                }
                                error={errors.rate}
                                hint={rate > 0 ? equivalent : undefined}
                                required
                            >
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={data.rate}
                                    onChange={(e) =>
                                        setData('rate', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Shift starts"
                                error={errors.shift_start}
                            >
                                <Input
                                    type="time"
                                    value={data.shift_start}
                                    onChange={(e) =>
                                        setData('shift_start', e.target.value)
                                    }
                                />
                            </Field>
                            <Field label="Shift ends" error={errors.shift_end}>
                                <Input
                                    type="time"
                                    value={data.shift_end}
                                    onChange={(e) =>
                                        setData('shift_end', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Rest days"
                                error={errors.rest_days}
                                className="sm:col-span-2"
                            >
                                <div className="flex flex-wrap gap-2">
                                    {weekdays.map((day) => (
                                        <button
                                            key={day.value}
                                            type="button"
                                            aria-pressed={data.rest_days.includes(
                                                day.value,
                                            )}
                                            onClick={() =>
                                                toggleRestDay(day.value)
                                            }
                                            className={cn(
                                                'h-9 min-w-12 rounded-lg border px-3 text-sm font-medium transition-colors',
                                                data.rest_days.includes(
                                                    day.value,
                                                )
                                                    ? 'border-primary bg-primary text-white'
                                                    : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                            )}
                                        >
                                            {day.label}
                                        </button>
                                    ))}
                                </div>
                            </Field>
                            <Field
                                label="Vacation leave (days a year)"
                                error={errors.vacation_leave_days}
                            >
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.5"
                                    value={data.vacation_leave_days}
                                    onChange={(e) =>
                                        setData(
                                            'vacation_leave_days',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Sick leave (days a year)"
                                error={errors.sick_leave_days}
                            >
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.5"
                                    value={data.sick_leave_days}
                                    onChange={(e) =>
                                        setData(
                                            'sick_leave_days',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </CardBody>
                    </Card>
                </div>

                <div className="grid content-start gap-6">
                    <Card>
                        <CardHeader title="Government" />
                        <CardBody className="grid gap-4">
                            <Checkbox
                                id="has_government_deductions"
                                label="Deduct contributions and tax"
                                description="SSS, PhilHealth, Pag-IBIG and withholding tax on each payslip."
                                checked={data.has_government_deductions}
                                onChange={(e) =>
                                    setData(
                                        'has_government_deductions',
                                        e.target.checked,
                                    )
                                }
                            />
                            {text('tin', 'TIN')}
                            {text('sss_number', 'SSS no.')}
                            {text('philhealth_number', 'PhilHealth no.')}
                            {text('pagibig_number', 'Pag-IBIG no.')}
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title="Access" />
                        <CardBody className="grid gap-4">
                            <Field
                                label="User login"
                                error={errors.user_id}
                                hint="Needed for the time clock. An agent's commissions are paid through this link."
                            >
                                <Select
                                    value={data.user_id}
                                    onChange={(e) =>
                                        setData('user_id', e.target.value)
                                    }
                                >
                                    <option value="">No login</option>
                                    {users.map((user) => (
                                        <option key={user.id} value={user.id}>
                                            {user.name} ({user.email})
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Checkbox
                                id="is_active"
                                label="Active"
                                checked={data.is_active}
                                onChange={(e) =>
                                    setData('is_active', e.target.checked)
                                }
                            />
                        </CardBody>
                    </Card>
                    <Button type="submit" disabled={processing}>
                        {employee ? 'Save changes' : 'Add employee'}
                    </Button>
                </div>
            </form>
        </>
    );
}
