import '@fontsource/instrument-serif/400-italic.css';
import { Link } from '@inertiajs/react';
import { Check } from 'lucide-react';
import LogoMuniCAS from '@/components/logo-municas';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const BENEFICIOS = [
    'Postulantes: una sola cuenta para todas las municipalidades.',
    'Personal municipal: acceso con doble factor y datos aislados por municipalidad.',
    'Cada acción queda registrada en la auditoría.',
];

/**
 * Inicio de sesión en dos columnas (FR-037, prototipo `login-v2.html`): panel de marca
 * con el verde de la marca y texto blanco, y columna del formulario. El formulario va
 * primero en el documento: en celular se ve arriba y el panel queda como una franja
 * con el logo y la frase; desde `lg` el panel pasa a la izquierda con los beneficios.
 */
export default function AuthDosColumnasLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col bg-background lg:flex-row-reverse">
            <main className="flex flex-1 items-center justify-center px-6 py-10 md:px-10 lg:py-12">
                <div className="flex w-full max-w-md flex-col gap-6">
                    <div className="flex flex-col gap-1.5">
                        <h1 className="text-titulo-pagina font-bold">
                            {title}
                        </h1>
                        <p className="text-cuerpo text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </div>
            </main>

            <aside className="flex flex-col gap-5 bg-primary px-6 py-8 text-primary-foreground md:px-10 lg:w-5/12 lg:max-w-xl lg:shrink-0 lg:justify-between lg:gap-10 lg:p-12">
                <Link
                    href={home()}
                    className="w-fit rounded-lg bg-card px-4 py-3 outline-none focus-visible:ring-2 focus-visible:ring-primary-foreground focus-visible:ring-offset-2 focus-visible:ring-offset-primary"
                >
                    <LogoMuniCAS tamano="grande" />
                </Link>

                <div className="flex max-w-lg flex-col gap-5">
                    <h2 className="text-titulo-tarjeta font-bold lg:text-titulo-pagina">
                        Convocatorias CAS municipales, de la publicación{' '}
                        <span className="font-acento font-normal italic">
                            al resultado
                        </span>
                    </h2>
                    <ul className="hidden flex-col gap-3.5 text-cuerpo lg:flex">
                        {BENEFICIOS.map((beneficio) => (
                            <li key={beneficio} className="flex gap-2.5">
                                <Check
                                    aria-hidden="true"
                                    className="mt-0.5 size-5 shrink-0"
                                />
                                <span>{beneficio}</span>
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="text-ayuda text-primary-soft">
                    Contratación Administrativa de Servicios · D. Leg. 1057
                </p>
            </aside>
        </div>
    );
}
