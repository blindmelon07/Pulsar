import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Toaster } from '@/components/toaster';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

/**
 * Second sign-in step: a code from the authenticator app, or a recovery code.
 */
export default function TwoFactorChallenge({
    action,
    loginUrl,
}: {
    action: string;
    loginUrl: string;
}) {
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(action, { onError: () => reset('code') });
    }

    function toggle() {
        setUseRecovery((value) => !value);
        reset('code');
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-sidebar px-4">
            <Head title="Enter your code" />
            <div className="w-full max-w-sm">
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4 rounded-xl bg-white p-6 shadow-xl"
                >
                    <div className="flex flex-col gap-1 text-center">
                        <h1 className="text-lg font-semibold text-slate-900">
                            {useRecovery
                                ? 'Enter a recovery code'
                                : 'Enter your code'}
                        </h1>
                        <p className="text-sm text-slate-500">
                            {useRecovery
                                ? 'Use one of the recovery codes you saved when you turned on two-factor sign-in.'
                                : 'Open your authenticator app and enter the 6-digit code for Pulsar.'}
                        </p>
                    </div>
                    <Field
                        label={useRecovery ? 'Recovery code' : 'Code'}
                        htmlFor="code"
                        error={errors.code}
                    >
                        <Input
                            key={useRecovery ? 'recovery' : 'totp'}
                            id="code"
                            autoFocus
                            autoComplete="one-time-code"
                            inputMode={useRecovery ? 'text' : 'numeric'}
                            maxLength={useRecovery ? 32 : 7}
                            className="text-center font-mono text-lg tracking-widest"
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            aria-invalid={!!errors.code}
                        />
                    </Field>
                    <Button
                        type="submit"
                        disabled={processing || data.code.trim() === ''}
                    >
                        {processing ? 'Checking…' : 'Sign in'}
                    </Button>
                    <div className="flex justify-between text-xs">
                        <button
                            type="button"
                            onClick={toggle}
                            className="text-slate-500 hover:text-slate-800"
                        >
                            {useRecovery
                                ? 'Use the app code instead'
                                : 'Lost your phone? Use a recovery code'}
                        </button>
                        <Link
                            href={loginUrl}
                            className="text-slate-500 hover:text-slate-800"
                        >
                            Back
                        </Link>
                    </div>
                </form>
            </div>
            <Toaster />
        </div>
    );
}
