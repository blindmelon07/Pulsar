import { Link, usePage } from '@inertiajs/react';
import { AlertTriangle, Clock } from 'lucide-react';
import { useCan } from '@/hooks/use-can';
import { cn } from '@/lib/utils';
import { index as billingIndex } from '@/routes/billing';

/**
 * Shows the free-trial countdown, an overdue payment or read-only notice above every page of the app.
 */
export function SubscriptionBanner() {
    const { subscription } = usePage().props;
    const can = useCan();
    const warnDays = 7;

    if (
        !subscription ||
        subscription.status === 'active' ||
        (subscription.status === 'trialing' &&
            (subscription.days_left ?? 0) > warnDays)
    ) {
        return null;
    }

    const message = {
        trialing: `Your free trial ends in ${subscription.days_left} day${subscription.days_left === 1 ? '' : 's'}.`,
        grace: `Your subscription ended on ${subscription.ends_at}. The system turns read-only on ${subscription.grace_ends_at}.`,
        read_only:
            'Your subscription has ended. You can still view everything, but nothing can be changed until you renew.',
        suspended: 'This account is suspended.',
        active: '',
    }[subscription.status];

    const urgent = subscription.status !== 'trialing';

    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2 text-sm sm:px-6 lg:px-8 print:hidden',
                urgent
                    ? 'bg-red-50 text-red-800'
                    : 'bg-primary-soft text-slate-800',
            )}
        >
            {urgent ? (
                <AlertTriangle className="size-4 shrink-0" />
            ) : (
                <Clock className="size-4 shrink-0" />
            )}
            <span>{message}</span>
            {can('billing.manage') ? (
                <Link
                    href={billingIndex.url()}
                    className="font-medium underline underline-offset-2"
                >
                    {subscription.status === 'trialing'
                        ? 'Choose a plan'
                        : 'Renew now'}
                </Link>
            ) : (
                <span className="text-xs opacity-80">
                    Ask your administrator to renew.
                </span>
            )}
        </div>
    );
}
