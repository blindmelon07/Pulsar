import type { Auth } from '@/types/auth';
import type { Toast } from '@/types/models';
import type { CompletedSale } from '@/types/sales';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            tenant: { id: string; name: string } | null;
            [key: string]: unknown;
        };
        flashDataType: {
            toast?: Toast;
            completedSale?: CompletedSale;
        };
    }
}
