import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Toaster } from '@/components/toaster';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword() {
    const form = useForm({ email: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(email.url());
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-sidebar px-4">
            <Head title="Forgot password" />
            <form
                onSubmit={submit}
                className="flex w-full max-w-sm flex-col gap-4 rounded-xl bg-white p-6 shadow-xl"
            >
                <div>
                    <h1 className="text-lg font-semibold text-slate-900">
                        Forgot your password?
                    </h1>
                    <p className="text-sm text-slate-500">
                        Enter your email and we will send you a link to set a
                        new one.
                    </p>
                </div>
                <Field label="Email" htmlFor="email" error={form.errors.email}>
                    <Input
                        id="email"
                        type="email"
                        autoComplete="username"
                        autoFocus
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        aria-invalid={!!form.errors.email}
                    />
                </Field>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Sending…' : 'Send reset link'}
                </Button>
                <Link
                    href={login.url()}
                    className="text-center text-sm text-slate-500 hover:text-slate-800"
                >
                    Back to sign in
                </Link>
            </form>
            <Toaster />
        </div>
    );
}
