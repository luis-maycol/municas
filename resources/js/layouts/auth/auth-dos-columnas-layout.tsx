import '@fontsource/instrument-serif/400-italic.css';
import { Link } from '@inertiajs/react';
import { History, LockKeyhole, UserRound } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import emblemaMuniCAS from '../../../images/logo-municas-simbolo.svg';
import LogoMuniCAS from '@/components/logo-municas';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const BENEFICIOS: { icono: LucideIcon; titulo: string; texto: string }[] = [
    {
        icono: UserRound,
        titulo: 'Postulantes',
        texto: 'Una sola cuenta para todas las municipalidades.',
    },
    {
        icono: LockKeyhole,
        titulo: 'Personal municipal',
        texto: 'Doble factor y datos aislados por municipalidad.',
    },
    {
        icono: History,
        titulo: 'Auditoría',
        texto: 'Cada acción queda registrada con fecha y hora.',
    },
];

const ETIQUETAS_DEL_PIE = ['Ley 29733 · Datos personales', 'WCAG 2.1 AA'];

/**
 * Inicio de sesión y su continuación en dos columnas (FR-037, R-30, R-34, R-35; prototipo
 * `login-v3.html`). Panel de marca con el verde de la marca, degradados suaves, cuadrícula
 * tenue y el emblema como marca de agua; el texto va a la izquierda y solo el logo se centra.
 * En celular el panel es una cabecera compacta (logo, etiqueta y titular) sobre el formulario;
 * desde `lg` es la columna izquierda con la bajada, los beneficios y el pie.
 */
export default function AuthDosColumnasLayout({
    children,
    title,
    description,
    saludo,
    pie,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col bg-background lg:flex-row">
            <aside className="relative flex flex-col overflow-hidden px-6 pt-7 pb-8 text-primary-foreground fondo-panel-marca lg:w-[46%] lg:min-w-[440px] lg:shrink-0 lg:px-14 lg:pt-10 lg:pb-8">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 cuadricula-panel-marca"
                />
                <img
                    src={emblemaMuniCAS}
                    alt=""
                    aria-hidden="true"
                    width={690}
                    height={690}
                    className="pointer-events-none absolute -right-40 -bottom-40 hidden size-[560px] opacity-[0.04] brightness-0 invert lg:block"
                />

                <Link
                    href={home()}
                    className="relative self-center rounded-lg p-2 outline-none focus-visible:ring-2 focus-visible:ring-primary-foreground focus-visible:ring-offset-2 focus-visible:ring-offset-primary lg:mt-2"
                >
                    <LogoMuniCAS variante="sobre-oscuro" />
                </Link>

                <div className="relative w-full max-w-[540px] pt-7 lg:m-auto lg:py-7">
                    <p className="mb-5 inline-flex items-center gap-2 rounded-full border border-logo-dorado-claro/40 bg-logo-dorado-claro/8 px-3.5 py-1.5 text-ayuda font-semibold text-logo-dorado-claro lg:mb-6">
                        <span
                            aria-hidden="true"
                            className="size-1.5 rounded-full bg-logo-dorado-claro"
                        />
                        Contratación CAS · D. Leg. 1057
                    </p>
                    <p className="text-titulo-seccion font-extrabold tracking-[-0.025em] lg:mb-5">
                        Convocatorias CAS municipales, de la publicación{' '}
                        <span className="font-acento text-[1.15em] font-normal tracking-normal text-logo-dorado-claro italic">
                            al resultado
                        </span>
                    </p>
                    <p className="mb-7 hidden text-cuerpo text-primary-foreground/80 lg:block">
                        Una plataforma para que cada municipalidad publique,
                        reciba expedientes y evalúe con trazabilidad.
                    </p>
                    <ul className="hidden gap-2.5 lg:grid">
                        {BENEFICIOS.map(({ icono: Icono, titulo, texto }) => (
                            <li
                                key={titulo}
                                className="flex items-start gap-3.5 rounded-xl border border-primary-foreground/10 bg-primary-foreground/5 px-4 py-3 text-cuerpo text-primary-foreground/90"
                            >
                                <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-logo-dorado-claro/15 text-logo-dorado-claro">
                                    <Icono
                                        aria-hidden="true"
                                        className="size-[18px]"
                                    />
                                </span>
                                <div>
                                    <b className="mb-0.5 block font-bold text-primary-foreground">
                                        {titulo}
                                    </b>
                                    {texto}
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>

                <div className="relative hidden w-full max-w-[540px] flex-wrap gap-2.5 text-ayuda text-primary-foreground/70 lg:mx-auto lg:flex">
                    {ETIQUETAS_DEL_PIE.map((etiqueta) => (
                        <span
                            key={etiqueta}
                            className="rounded-full border border-primary-foreground/15 px-3 py-1"
                        >
                            {etiqueta}
                        </span>
                    ))}
                </div>
            </aside>

            <main className="flex flex-1 items-center justify-center px-4 pt-6 pb-10 sm:px-8 lg:py-12">
                <div className="flex w-full max-w-[440px] flex-col gap-6">
                    <div className="flex flex-col gap-6 rounded-2xl border bg-card px-5 py-7 shadow-tarjeta-acceso sm:px-9 sm:py-10">
                        <div className="flex flex-col gap-2">
                            {saludo && (
                                <p className="font-acento text-saludo text-logo-cas italic">
                                    {saludo}
                                </p>
                            )}
                            <h1 className="text-titulo-pagina font-extrabold tracking-[-0.02em]">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-cuerpo text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                        {children}
                    </div>
                    {pie}
                </div>
            </main>
        </div>
    );
}
