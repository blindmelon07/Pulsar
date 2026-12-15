import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Checkbox, Input } from '@/components/ui/input';
import { Toaster } from '@/components/toaster';
import { clearPosCache } from '@/lib/offline-pos';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

export default function Login({ email }: { email: string }) {
    const { tenant } = usePage().props;
    const { data, setData, post, processing, errors, reset } = useForm({
        email,
        password: '',
        remember: false,
    });

    useEffect(() => clearPosCache(), []);

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { onFinish: () => reset('password') });
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-sidebar px-4">
            <Head title="Sign in" />
            <div className="w-full max-w-sm">
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4 rounded-xl bg-white p-6 shadow-xl"
                >
                    <div className="mb-2 flex flex-col items-center gap-1 text-center">
                        <img
                            src="/images/pulsar-logo.png"
                            alt="Pulsar"
                            className="h-auto w-64"
                        />
                        <h1 className="sr-only">Pulsar POS</h1>
                        <p className="text-sm text-slate-500">
                            {tenant
                                ? `Sign in to ${tenant.name}`
                                : 'Sign in to continue'}
                        </p>
                    </div>
                    <Field label="Email" htmlFor="email" error={errors.email}>
                        <Input
                            id="email"
                            type="email"
                            autoComplete="username"
                            autoFocus={!email}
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
                            autoFocus={!!email}
                            type="password"
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) =>
                                setData('password', e.target.value)
                            }
                            aria-invalid={!!errors.password}
                        />
                    </Field>
                    <div className="-mt-2 text-right">
                        <Link
                            href={request.url()}
                            className="text-xs text-slate-500 hover:text-slate-800"
                        >
                            Forgot password?
                        </Link>
                    </div>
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
            <Toaster />
        </div>
    );
}
