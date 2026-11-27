import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import BarraLanding from '@/components/landing/barra-landing';
import type { InicioDeCuenta } from '@/components/landing/barra-landing';
import PieLanding from '@/components/landing/pie-landing';
import LogoMuniCAS from '@/components/logo-municas';
import TextLink from '@/components/text-link';
import { home, login } from '@/routes';
import type { Auth } from '@/types';

/**
 * Páginas públicas del ciudadano (registro, política de privacidad): barra superior con el
 * logo y una columna centrada, según el prototipo y docs/design.md.
 */
export default function PublicoLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage<{ auth: Partial<Auth> }>().props;

    return (
        <div className="min-h-svh bg-background text-foreground">
            <header className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-b border-border bg-card px-4 py-4 sm:px-8 lg:px-16">
                <Link
                    href={home()}
                    className="rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <LogoMuniCAS />
                </Link>

                {!auth.user && (
                    <p className="text-ayuda text-muted-foreground">
                        ¿Ya tienes cuenta?{' '}
                        <TextLink href={login()} className="font-semibold">
                            Iniciar sesión
                        </TextLink>
                    </p>
                )}
            </header>

            <main className="mx-auto w-full max-w-[760px] px-4 pt-8 pb-16 sm:px-6 sm:pt-12">
                {children}
            </main>
        </div>
    );
}

/**
 * Inicio de «Ir a mi panel» según la cuenta compartida, como lo decide la landing.
 */
function inicioDe(auth: Partial<Auth>): InicioDeCuenta {
    const usuario = auth.user as { rol?: string } | null | undefined;

    if (!usuario) {
        return null;
    }

    return usuario.rol === 'postulante' ? 'postulante' : 'panel';
}

/**
 * Portal público de convocatorias (R-80): la barra en píldora y el pie de la landing, sin su
 * lienzo enmarcado, y una columna amplia para el catálogo en tabla desde 1024 px.
 */
export function PortalLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage<{ auth: Partial<Auth> }>().props;

    return (
        <div className="min-h-svh bg-background text-foreground">
            <BarraLanding
                inicio={inicioDe(auth)}
                conDemo={false}
                variante="portal"
            />

            <main className="mx-auto w-full max-w-[1080px] px-4 pt-8 pb-16 sm:px-6 sm:pt-10">
                {children}
            </main>

            <PieLanding correoContacto={null} />
        </div>
    );
}
