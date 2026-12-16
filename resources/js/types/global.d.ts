import type { Auth } from '@/types/auth';
import type { Subscription } from '@/types/billing';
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
            subscription: Subscription | null;
            modules: string[];
            restaurant: boolean;
            superAdmin: { id: number; name: string; email: string } | null;
            [key: string]: unknown;
        };
        flashDataType: {
            toast?: Toast;
            completedSale?: CompletedSale;
            recoveryCodes?: string[];
        };
    }
}
