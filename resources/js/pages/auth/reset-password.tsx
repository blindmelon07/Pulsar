import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/password';

export default function ResetPassword({
    token,
    email,
}: {
    token: string;
    email: string;
}) {
    const form = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(store.url(), {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-sidebar px-4">
            <Head title="Set a new password" />
            <form
                onSubmit={submit}
                className="flex w-full max-w-sm flex-col gap-4 rounded-xl bg-white p-6 shadow-xl"
            >
                <h1 className="text-lg font-semibold text-slate-900">
                    Set a new password
                </h1>
                <Field label="Email" htmlFor="email" error={form.errors.email}>
                    <Input
                        id="email"
                        type="email"
                        autoComplete="username"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        aria-invalid={!!form.errors.email}
                    />
                </Field>
                <Field
                    label="New password"
                    htmlFor="password"
                    error={form.errors.password}
                >
                    <Input
                        id="password"
                        type="password"
                        autoComplete="new-password"
                        autoFocus
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                        aria-invalid={!!form.errors.password}
                    />
                </Field>
                <Field
                    label="Confirm new password"
                    htmlFor="password_confirmation"
                >
                    <Input
                        id="password_confirmation"
                        type="password"
                        autoComplete="new-password"
                        value={form.data.password_confirmation}
                        onChange={(e) =>
                            form.setData(
                                'password_confirmation',
                                e.target.value,
                            )
                        }
                    />
                </Field>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Saving…' : 'Change password'}
                </Button>
            </form>
        </div>
    );
}
