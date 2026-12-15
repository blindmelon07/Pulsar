import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { find, signUp } from '@/routes/central';

const modules = [
    'Point of sale, sales, quotations and returns',
    'Stock across warehouses, transfers and counts',
    'Purchasing, suppliers and expenses',
    'Routes, trips, field app and collections',
    'HR, payroll, BIR 2316 and remittances',
];

export default function Welcome({ domain }: { domain: string }) {
    const signUpForm = useForm({
        company_name: '',
        subdomain: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        website: '',
    });
    const findForm = useForm({ workspace: '' });

    function submitSignUp(event: FormEvent) {
        event.preventDefault();
        signUpForm.post(signUp.url(), {
            onError: () =>
                signUpForm.reset('password', 'password_confirmation'),
        });
    }

    function submitFind(event: FormEvent) {
        event.preventDefault();
        findForm.post(find.url());
    }

    const suggestSubdomain = (companyName: string) =>
        companyName
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .slice(0, 30);

    return (
        <div className="min-h-screen bg-sidebar px-4 py-10">
            <Head title="Start your business account" />
            <div className="mx-auto grid w-full max-w-5xl gap-8 lg:grid-cols-[1fr_26rem] lg:items-start">
                <div className="flex flex-col gap-6 text-white lg:pt-6">
                    <img
                        src="/images/pulsar-logo.png"
                        alt="Pulsar"
                        className="h-auto w-56 rounded-lg bg-white p-3"
                    />
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight">
                            Run your whole business from one place
                        </h1>
                        <p className="mt-2 text-slate-300">
                            Each business gets its own private workspace and
                            database. Sign up and you can start selling today.
                        </p>
                    </div>
                    <ul className="flex flex-col gap-2 text-sm text-slate-200">
                        {modules.map((module) => (
                            <li key={module} className="flex gap-2">
                                <span
                                    aria-hidden
                                    className="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary-soft"
                                />
                                {module}
                            </li>
                        ))}
                    </ul>

                    <form
                        onSubmit={submitFind}
                        className="flex flex-col gap-3 rounded-xl bg-white/5 p-4 ring-1 ring-white/10"
                    >
                        <p className="text-sm font-medium">
                            Already have an account?
                        </p>
                        <div className="flex gap-2">
                            <div className="flex min-w-0 flex-1 items-center rounded-md bg-white pr-3 text-sm text-slate-500">
                                <Input
                                    aria-label="Your business address"
                                    placeholder="your-business"
                                    className="min-w-0 border-0 shadow-none focus-visible:ring-0"
                                    value={findForm.data.workspace}
                                    onChange={(e) =>
                                        findForm.setData(
                                            'workspace',
                                            e.target.value,
                                        )
                                    }
                                />
                                <span className="shrink-0">.{domain}</span>
                            </div>
                            <Button
                                type="submit"
                                disabled={findForm.processing}
                            >
                                Go
                            </Button>
                        </div>
                        {findForm.errors.workspace && (
                            <p className="text-xs text-red-300">
                                {findForm.errors.workspace}
                            </p>
                        )}
                    </form>
                </div>

                <form
                    onSubmit={submitSignUp}
                    className="flex flex-col gap-4 rounded-xl bg-white p-6 shadow-xl"
                >
                    <div>
                        <h2 className="text-lg font-semibold text-slate-900">
                            Create your business account
                        </h2>
                        <p className="text-sm text-slate-500">
                            You will be the administrator. We will email you a
                            link to confirm.
                        </p>
                    </div>
                    <Field
                        label="Business name"
                        htmlFor="company_name"
                        error={signUpForm.errors.company_name}
                        required
                    >
                        <Input
                            id="company_name"
                            autoFocus
                            value={signUpForm.data.company_name}
                            onChange={(e) => {
                                const previousSuggestion = suggestSubdomain(
                                    signUpForm.data.company_name,
                                );
                                signUpForm.setData((data) => ({
                                    ...data,
                                    company_name: e.target.value,
                                    subdomain:
                                        data.subdomain === previousSuggestion
                                            ? suggestSubdomain(e.target.value)
                                            : data.subdomain,
                                }));
                            }}
                            aria-invalid={!!signUpForm.errors.company_name}
                        />
                    </Field>
                    <Field
                        label="Your address"
                        htmlFor="subdomain"
                        error={signUpForm.errors.subdomain}
                        hint="Letters, numbers and dashes. This is where your team signs in."
                        required
                    >
                        <div className="flex items-center gap-1 text-sm text-slate-500">
                            <Input
                                id="subdomain"
                                className="min-w-0 flex-1"
                                value={signUpForm.data.subdomain}
                                onChange={(e) =>
                                    signUpForm.setData(
                                        'subdomain',
                                        e.target.value.toLowerCase(),
                                    )
                                }
                                aria-invalid={!!signUpForm.errors.subdomain}
                            />
                            <span className="shrink-0">.{domain}</span>
                        </div>
                    </Field>
                    <Field
                        label="Your name"
                        htmlFor="name"
                        error={signUpForm.errors.name}
                        required
                    >
                        <Input
                            id="name"
                            autoComplete="name"
                            value={signUpForm.data.name}
                            onChange={(e) =>
                                signUpForm.setData('name', e.target.value)
                            }
                            aria-invalid={!!signUpForm.errors.name}
                        />
                    </Field>
                    <Field
                        label="Email"
                        htmlFor="email"
                        error={signUpForm.errors.email}
                        required
                    >
                        <Input
                            id="email"
                            type="email"
                            autoComplete="email"
                            value={signUpForm.data.email}
                            onChange={(e) =>
                                signUpForm.setData('email', e.target.value)
                            }
                            aria-invalid={!!signUpForm.errors.email}
                        />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Password"
                            htmlFor="password"
                            error={signUpForm.errors.password}
                            required
                        >
                            <Input
                                id="password"
                                type="password"
                                autoComplete="new-password"
                                value={signUpForm.data.password}
                                onChange={(e) =>
                                    signUpForm.setData(
                                        'password',
                                        e.target.value,
                                    )
                                }
                                aria-invalid={!!signUpForm.errors.password}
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
                                value={signUpForm.data.password_confirmation}
                                onChange={(e) =>
                                    signUpForm.setData(
                                        'password_confirmation',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    <div
                        aria-hidden
                        className="absolute -left-[9999px] h-0 overflow-hidden"
                    >
                        <label htmlFor="website">Website</label>
                        <input
                            id="website"
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                            value={signUpForm.data.website}
                            onChange={(e) =>
                                signUpForm.setData('website', e.target.value)
                            }
                        />
                    </div>
                    <Button type="submit" disabled={signUpForm.processing}>
                        {signUpForm.processing ? 'Sending…' : 'Create account'}
                    </Button>
                </form>
            </div>
        </div>
    );
}
