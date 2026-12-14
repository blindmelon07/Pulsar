import type { BadgeTone } from '@/components/ui/badge';

export type LoanStatus = 'open' | 'paid' | 'cancelled';

export const loanStatusTone: Record<LoanStatus, BadgeTone> = {
    open: 'amber',
    paid: 'green',
    cancelled: 'gray',
};

export const loanStatusLabel: Record<LoanStatus, string> = {
    open: 'Open',
    paid: 'Paid',
    cancelled: 'Cancelled',
};
