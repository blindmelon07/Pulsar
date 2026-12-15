import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';

const tones: Record<string, BadgeTone> = {
    trialing: 'blue',
    active: 'green',
    grace: 'amber',
    read_only: 'red',
    suspended: 'red',
};

export function SubscriptionStatusBadge({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return <Badge tone={tones[status] ?? 'gray'}>{label}</Badge>;
}
