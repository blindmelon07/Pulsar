import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input } from '@/components/ui/input';
import { index, store, update } from '@/routes/users';
import { destroy as resetTwoFactor } from '@/routes/users/two-factor';

type EditableUser = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    two_factor_enabled: boolean;
    roles: string[];
};

export default function UserForm({
    user,
    roles,
}: {
    user: EditableUser | null;
    roles: string[];
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        password_confirmation: '',
        is_active: user?.is_active ?? true,
        roles: user?.roles ?? [],
    });

    function toggleRole(role: string, checked: boolean) {
        setData(
            'roles',
            checked
                ? [...data.roles, role]
                : data.roles.filter((current) => current !== role),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (user) {
            put(update.url(user.id));
        } else {
            post(store.url());
        }
    }

    return (
        <>
            <PageHeader
                title={user ? user.name : 'New user'}
                backHref={index.url()}
            />

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Account" />
                    <CardBody className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Name"
                            htmlFor="name"
                            error={errors.name}
                            required
                        >
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Email"
                            htmlFor="email"
                            error={errors.email}
                            required
                        >
                            <Input
                                id="email"
                                type="email"
                                autoComplete="off"
                                value={data.email}
                                onChange={(e) =>
                                    setData('email', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Password"
                            htmlFor="password"
                            error={errors.password}
                            hint={
                                user
                                    ? 'Leave blank to keep the current password.'
                                    : undefined
                            }
                            required={!user}
                        >
                            <Input
                                id="password"
                                type="password"
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(e) =>
                                    setData('password', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Confirm password"
                            htmlFor="password_confirmation"
                        >
                            <Input
                                id="password_confirmation"
                                type="password"
                                autoComplete="new-password"
                                value={data.password_confirmation}
                                onChange={(e) =>
                                    setData(
                                        'password_confirmation',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader title="Access" />
                    <CardBody className="flex flex-col gap-4">
                        <div className="flex flex-col gap-3">
                            {roles.map((role) => (
                                <Checkbox
                                    key={role}
                                    id={`role-${role}`}
                                    label={
                                        role.charAt(0).toUpperCase() +
                                        role.slice(1)
                                    }
                                    checked={data.roles.includes(role)}
                                    onChange={(e) =>
                                        toggleRole(role, e.target.checked)
                                    }
                                />
                            ))}
                            {errors.roles && (
                                <p className="text-xs text-red-600">
                                    {errors.roles}
                                </p>
                            )}
                        </div>
                        <div className="border-t border-slate-100 pt-4">
                            <Checkbox
                                id="is_active"
                                label="Can sign in"
                                description="Turn off to block access without deleting the account."
                                checked={data.is_active}
                                onChange={(e) =>
                                    setData('is_active', e.target.checked)
                                }
                            />
                            {errors.is_active && (
                                <p className="mt-1 text-xs text-red-600">
                                    {errors.is_active}
                                </p>
                            )}
                        </div>
                        {user?.two_factor_enabled && (
                            <div className="flex flex-col gap-2 border-t border-slate-100 pt-4 text-sm">
                                <p className="text-slate-600">
                                    Two-factor sign-in is on.
                                </p>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="self-start"
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                `Turn off two-factor sign-in for ${user.name}? Do this only if they lost their phone and recovery codes.`,
                                            )
                                        ) {
                                            router.delete(
                                                resetTwoFactor.url(user.id),
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                >
                                    Turn off two-factor
                                </Button>
                            </div>
                        )}
                        <Button type="submit" disabled={processing}>
                            {user ? 'Save changes' : 'Create user'}
                        </Button>
                    </CardBody>
                </Card>
            </form>
        </>
    );
}
