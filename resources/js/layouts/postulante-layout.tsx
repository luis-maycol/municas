import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LogoMuniCAS from '@/components/logo-municas';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import { show as perfil } from '@/routes/postulante/perfil';
import { index as misPostulaciones } from '@/routes/postulante/postulaciones';
import { edit as seguridad } from '@/routes/security';

const CLASE_ENLACE =
    'inline-flex min-h-11 items-center rounded-lg px-3 text-celda font-medium text-muted-foreground no-underline transition-colors duration-150 hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

const CLASE_ENLACE_ACTIVO = 'bg-secondary font-semibold text-primary';

/**
 * Área del postulante: barra superior y columna centrada de hasta 820 px, según el
 * prototipo («Mi perfil») y docs/design.md. Objetivos táctiles de 44 px.
 */
export default function PostulanteLayout({
    children,
}: {
    children: ReactNode;
}) {
    const { auth } = usePage().props;
    const { currentUrl, isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    const enPerfil =
        isCurrentOrParentUrl('/postulante/perfil') ||
        isCurrentOrParentUrl('/postulante/formaciones') ||
        isCurrentOrParentUrl('/postulante/experiencias');

    // La lista y el asistente de cada postulación.
    const enPostulaciones =
        isCurrentUrl(misPostulaciones()) ||
        /\/postulacion(\/|$)/.test(currentUrl);

    // Configuración de la cuenta (settings/*): contraseña, doble factor y llaves de acceso.
    const enSeguridad = isCurrentOrParentUrl('/settings');

    return (
        <div className="min-h-svh bg-background text-foreground">
            <a
                href="#contenido"
                className="sr-only rounded-lg bg-card px-3 py-2 focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus-visible:ring-2 focus-visible:ring-ring"
            >
                Ir al contenido
            </a>

            <header className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3 border-b border-border bg-card px-4 py-3 sm:px-8 lg:px-16">
                <div className="flex flex-wrap items-center gap-x-8 gap-y-2">
                    <LogoMuniCAS />

                    <nav aria-label="Principal">
                        <ul className="flex flex-wrap gap-1">
                            <li>
                                <Link
                                    href={misPostulaciones()}
                                    aria-current={
                                        isCurrentUrl(misPostulaciones())
                                            ? 'page'
                                            : undefined
                                    }
                                    className={cn(
                                        CLASE_ENLACE,
                                        enPostulaciones && CLASE_ENLACE_ACTIVO,
                                    )}
                                >
                                    Mis postulaciones
                                </Link>
                            </li>
                            <li>
                                <Link
                                    href={perfil()}
                                    aria-current={
                                        isCurrentUrl(perfil())
                                            ? 'page'
                                            : undefined
                                    }
                                    className={cn(
                                        CLASE_ENLACE,
                                        enPerfil && CLASE_ENLACE_ACTIVO,
                                    )}
                                >
                                    Mi perfil
                                </Link>
                            </li>
                            <li>
                                <Link
                                    href={seguridad()}
                                    aria-current={
                                        isCurrentUrl(seguridad())
                                            ? 'page'
                                            : undefined
                                    }
                                    className={cn(
                                        CLASE_ENLACE,
                                        enSeguridad && CLASE_ENLACE_ACTIVO,
                                    )}
                                >
                                    Contraseña y seguridad
                                </Link>
                            </li>
                        </ul>
                    </nav>
                </div>

                <div className="flex flex-wrap items-center gap-x-2 text-ayuda text-muted-foreground">
                    <span className="break-words">{auth.user.name}</span>
                    <span aria-hidden="true">·</span>
                    <Link
                        href={logout()}
                        as="button"
                        onClick={() => router.flushAll()}
                        className={cn(CLASE_ENLACE, 'px-2 text-primary')}
                    >
                        Cerrar sesión
                    </Link>
                </div>
            </header>

            <main
                id="contenido"
                className="mx-auto w-full max-w-[820px] px-4 pt-8 pb-16 sm:px-6 sm:pt-10"
            >
                {children}
            </main>
        </div>
    );
}
