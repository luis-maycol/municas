import type { Auth } from '@/types/auth';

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
            municipalidadSlug: string | null;
            municipalidadEstado: 'activa' | 'suspendida' | 'de_baja' | null;
            /** Umbral del almacenamiento del plan alcanzado (80 o 100), solo para RRHH (005). */
            avisoAlmacenamiento?: number | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
