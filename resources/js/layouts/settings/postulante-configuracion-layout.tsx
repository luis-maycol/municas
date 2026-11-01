import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';

/**
 * Configuración de la cuenta dentro del área del postulante (`settings/*`): mismo contenido
 * que el personal, pero sin el menú lateral del panel ni su navegación de configuración; la
 * barra superior del postulante ya ofrece «Mi perfil» y «Contraseña y seguridad».
 */
export default function PostulanteConfiguracionLayout({
    children,
}: PropsWithChildren) {
    return (
        <>
            <Heading
                title="Contraseña y seguridad"
                description="Contraseña, doble factor y llaves de acceso de la cuenta"
            />

            <section className="space-y-12">{children}</section>
        </>
    );
}
