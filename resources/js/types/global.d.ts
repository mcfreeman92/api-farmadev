import type { Auth } from '@/types/auth';
import type { Panel } from '@/types/panel';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            logo: string | null;
            auth: Auth;
            modulosActivos: string[];
            panel: Panel | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
