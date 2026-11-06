import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
    /** Saludo sobre el título (solo el layout de dos columnas, R-35). */
    saludo?: string;
    /** Contenido bajo la tarjeta del formulario (solo el layout de dos columnas, R-35). */
    pie?: ReactNode;
};
