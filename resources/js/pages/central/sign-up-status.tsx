import { Head, Link } from '@inertiajs/react';
import { CircleAlert, MailCheck } from 'lucide-react';
import { home } from '@/routes/central';

type Props = {
    status: 'sent' | 'awaiting' | 'invalid' | 'taken';
    email: string | null;
};

const content = {
    sent: {
        title: 'Check your email',
        body: (email: string | null) =>
            `We sent a confirmation link to ${email ?? 'your email'}. Open it to create your workspace. If it does not arrive in a few minutes, check your spam folder or sign up again.`,
    },
    awaiting: {
        title: 'Email confirmed',
        body: (email: string | null) =>
            `Thanks! We are preparing your workspace and will email ${email ?? 'you'} a sign-in link as soon as it is ready, usually within one business day.`,
    },
    invalid: {
        title: 'This link has expired',
        body: () =>
            'The confirmation link is no longer valid or was already used. Please sign up again to get a new one.',
    },
    taken: {
        title: 'That address was just taken',
        body: () =>
            'Someone else confirmed a business with the same address first. Please sign up again with a different address.',
    },
};

export default function SignUpStatus({ status, email }: Props) {
    const { title, body } = content[status];

    return (
        <div className="flex min-h-screen items-center justify-center bg-sidebar px-4">
            <Head title={title} />
            <div className="flex w-full max-w-md flex-col items-center gap-3 rounded-xl bg-white p-8 text-center shadow-xl">
                <div
                    className={
                        status === 'sent' || status === 'awaiting'
                            ? 'rounded-full bg-primary-soft p-3 text-primary'
                            : 'rounded-full bg-amber-50 p-3 text-amber-700'
                    }
                >
                    {status === 'sent' || status === 'awaiting' ? (
                        <MailCheck className="size-6" />
                    ) : (
                        <CircleAlert className="size-6" />
                    )}
                </div>
                <h1 className="text-lg font-semibold text-slate-900">
                    {title}
                </h1>
                <p className="text-sm text-slate-600">{body(email)}</p>
                <Link
                    href={home.url()}
                    className="mt-2 text-sm font-medium text-primary hover:underline"
                >
                    {status === 'sent' || status === 'awaiting'
                        ? 'Back to Pulsar'
                        : 'Sign up again'}
                </Link>
            </div>
        </div>
    );
}
