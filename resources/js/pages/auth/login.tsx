import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Checkbox, Input } from '@/components/ui/input';
import { store } from '@/routes/login';

export default function Login() {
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
            <Head title="Sign in" />
            <div className="w-full max-w-sm">
                <div className="mb-8 flex flex-col items-center gap-3 text-center">
                    <div className="flex size-12 items-center justify-center rounded-xl bg-primary text-xl font-bold text-white">
                        P
                    </div>
                    <div>
                        <h1 className="text-xl font-semibold text-white">
                            Pulsar POS
                        </h1>
                        <p className="text-sm text-slate-400">
                            Sign in to continue
                        </p>
                    </div>
                </div>
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4 rounded-xl bg-white p-6 shadow-xl"
                >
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
                            onChange={(e) =>
                                setData('password', e.target.value)
                            }
                            aria-invalid={!!errors.password}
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
        </div>
    );
}
