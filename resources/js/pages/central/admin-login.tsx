import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Checkbox, Input } from '@/components/ui/input';
import { store } from '@/routes/admin/login';

export default function AdminLogin() {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { onFinish: () => reset('password') });
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-sidebar px-4">
            <Head title="Pulsar admin" />
            <form
                onSubmit={submit}
                className="flex w-full max-w-sm flex-col gap-4 rounded-xl bg-white p-6 shadow-xl"
            >
                <div className="mb-2 flex flex-col items-center gap-1 text-center">
                    <img
                        src="/images/pulsar-logo.png"
                        alt="Pulsar"
                        className="h-auto w-56"
                    />
                    <h1 className="text-sm font-medium text-slate-500">
                        Platform administration
                    </h1>
                </div>
                <Field label="Email" htmlFor="email" error={errors.email}>
                    <Input
                        id="email"
                        type="email"
                        autoComplete="username"
                        autoFocus
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        aria-invalid={!!errors.email}
                    />
                </Field>
                <Field
                    label="Password"
                    htmlFor="password"
                    error={errors.password}
                >
                    <Input
                        id="password"
                        type="password"
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                    />
                </Field>
                <Checkbox
                    id="remember"
                    label="Keep me signed in"
                    checked={data.remember}
                    onChange={(e) => setData('remember', e.target.checked)}
                />
                <Button type="submit" disabled={processing}>
                    {processing ? 'Signing in…' : 'Sign in'}
                </Button>
            </form>
        </div>
    );
}
