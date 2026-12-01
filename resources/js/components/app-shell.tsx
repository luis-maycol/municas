import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import type { AppVariant } from '@/types';

type Props = {
    children: ReactNode;
    variant?: AppVariant;
};

/**
 * Aviso de solo lectura para el personal de una municipalidad suspendida (FR-004). En la
 * variante con barra lateral se muestra al inicio del contenido, porque la barra es fija y
 * taparía un aviso puesto encima de todo.
 */
export function AvisoDeSuspension({ className }: { className?: string }) {
    const { municipalidadEstado } = usePage().props;

    if (municipalidadEstado !== 'suspendida') {
        return null;
    }

    return (
        <Alert variant="warning" role="status" className={className}>
            <AlertTitle className="text-warning">
                La municipalidad está suspendida
            </AlertTitle>
            <AlertDescription className="text-warning">
                Solo se permite consultar. Crear, modificar, invitar o
                desactivar quedan bloqueados hasta que el Súper Admin la
                reactive. Se puede iniciar y cerrar sesión, y cuidar la
                seguridad de la cuenta: doble factor, contraseña y llaves de
                acceso.
            </AlertDescription>
        </Alert>
    );
}

/**
 * Aviso del almacenamiento del plan para RRHH (FR-017a, R-92): al 80 % y al 100 %. Nunca bloquea
 * a los postulantes: solo avisa para pedir más espacio a tiempo.
 */
export function AvisoDeAlmacenamiento({ className }: { className?: string }) {
    const { avisoAlmacenamiento } = usePage().props;

    if (avisoAlmacenamiento !== 80 && avisoAlmacenamiento !== 100) {
        return null;
    }

    return (
        <Alert variant="warning" role="status" className={className}>
            <AlertTitle className="text-warning">
                {avisoAlmacenamiento === 100
                    ? 'Se alcanzó el almacenamiento del plan'
                    : 'El almacenamiento del plan está al 80 %'}
            </AlertTitle>
            <AlertDescription className="text-warning">
                Las postulaciones se siguen recibiendo con normalidad. El
                detalle está en «Mi plan», donde también se puede solicitar un
                plan con más espacio.
            </AlertDescription>
        </Alert>
    );
}

export function AppShell({ children, variant = 'sidebar' }: Props) {
    const isOpen = usePage().props.sidebarOpen;

    if (variant === 'header') {
        return (
            <div className="flex min-h-screen w-full flex-col">
                <AvisoDeSuspension className="rounded-none" />
                {children}
            </div>
        );
    }

    // Los tooltips solo aparecen en el menú lateral; su proveedor vive aquí y no en app.tsx,
    // para que la landing no descargue Radix Tooltip ni Floating UI.
    return (
        <TooltipProvider delayDuration={0}>
            <SidebarProvider defaultOpen={isOpen}>{children}</SidebarProvider>
        </TooltipProvider>
    );
}
