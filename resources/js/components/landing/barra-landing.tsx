import { Link } from '@inertiajs/react';
import { ArrowRight, Menu } from 'lucide-react';
import { useState } from 'react';
import LogoMuniCAS from '@/components/logo-municas';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { dashboard, home, login } from '@/routes';
import portal from '@/routes/portal';
import { show as perfilDelPostulante } from '@/routes/postulante/perfil';

export type InicioDeCuenta = 'postulante' | 'panel' | null;

/**
 * `landing`: anclas de las secciones de la portada. `portal`: el catálogo de convocatorias y la
 * portada para municipalidades (R-80: el portal usa la misma barra).
 */
export type VarianteDeBarra = 'landing' | 'portal';

const SECCIONES = [
    { ancla: '#producto', texto: 'Producto' },
    { ancla: '#como-funciona', texto: 'Cómo funciona' },
    { ancla: '#planes', texto: 'Planes' },
    { ancla: '#preguntas', texto: 'Preguntas' },
] as const;

/** Enlace de la landing al portal para el ciudadano (FR-036). */
const ENLACE_AL_PORTAL = {
    texto: 'Ver convocatorias abiertas',
    href: portal.index(),
};

const ENLACES_DEL_PORTAL = [
    { texto: 'Convocatorias', href: portal.index() },
    { texto: 'Para municipalidades', href: home() },
];

const ENLACE =
    'rounded-full px-3 py-2 text-etiqueta font-medium text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/**
 * Acceso de la cuenta (FR-014): «Iniciar sesión» sin sesión; con sesión, «Ir a mi panel»
 * hacia el inicio de su tipo de cuenta (contracts/rutas-http.md §Destino).
 */
function accesoDeCuenta(inicio: InicioDeCuenta) {
    if (inicio === 'postulante') {
        return { texto: 'Ir a mi panel', href: perfilDelPostulante() };
    }

    if (inicio === 'panel') {
        return { texto: 'Ir a mi panel', href: dashboard() };
    }

    return { texto: 'Iniciar sesión', href: login() };
}

/**
 * Barra flotante en píldora de la landing: logo, anclas de sección, «Ver convocatorias abiertas»,
 * acceso de la cuenta y «Solicitar demo». En el portal (`variante="portal"`) cambia las anclas
 * por los enlaces al catálogo y a la portada. En celular, las anclas, el acceso y «Solicitar demo» pasan a un menú
 * compacto (Sheet), para que la barra quepa aunque el texto esté ampliado. Sin forma de pedir
 * la demo (`conDemo` falso: sin correo de contacto y sin formulario), el botón no se muestra.
 */
export default function BarraLanding({
    inicio,
    conDemo,
    variante = 'landing',
}: {
    inicio: InicioDeCuenta;
    conDemo: boolean;
    variante?: VarianteDeBarra;
}) {
    const [menuAbierto, setMenuAbierto] = useState(false);
    const acceso = accesoDeCuenta(inicio);
    const enlaces =
        variante === 'landing' ? [ENLACE_AL_PORTAL] : ENLACES_DEL_PORTAL;

    return (
        <header className="sticky top-3 z-40 px-3 pt-3 sm:px-6">
            <nav
                aria-label="Principal"
                className="mx-auto flex max-w-[1080px] items-center justify-between gap-2 rounded-full border border-border bg-card py-2 pr-2 pl-4"
            >
                <Link
                    href={home()}
                    className="rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <LogoMuniCAS />
                </Link>

                <ul className="hidden items-center gap-1 lg:flex">
                    {variante === 'landing' &&
                        SECCIONES.map((seccion) => (
                            <li key={seccion.ancla}>
                                <a href={seccion.ancla} className={ENLACE}>
                                    {seccion.texto}
                                </a>
                            </li>
                        ))}
                    {enlaces.map((enlace) => (
                        <li key={enlace.texto}>
                            <Link href={enlace.href} className={ENLACE}>
                                {enlace.texto}
                            </Link>
                        </li>
                    ))}
                </ul>

                <div className="flex items-center gap-1">
                    <Link
                        href={acceso.href}
                        className={`${ENLACE} hidden font-semibold lg:inline-flex`}
                    >
                        {acceso.texto}
                    </Link>

                    {conDemo && (
                        <Button
                            asChild
                            className="hidden h-11 rounded-full px-5 sm:inline-flex"
                        >
                            <a href="#demo">
                                Solicitar demo
                                <ArrowRight aria-hidden="true" />
                            </a>
                        </Button>
                    )}

                    <Sheet open={menuAbierto} onOpenChange={setMenuAbierto}>
                        <SheetTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="rounded-full lg:hidden"
                                aria-label="Abrir el menú"
                                aria-expanded={menuAbierto}
                            >
                                <Menu aria-hidden="true" className="size-5" />
                            </Button>
                        </SheetTrigger>

                        <SheetContent side="right" className="gap-2 p-6">
                            <SheetHeader className="p-0">
                                <SheetTitle>Menú</SheetTitle>
                                <SheetDescription>
                                    Secciones de la página y acceso a tu cuenta.
                                </SheetDescription>
                            </SheetHeader>

                            <ul className="flex flex-col gap-1">
                                {variante === 'landing' &&
                                    SECCIONES.map((seccion) => (
                                        <li key={seccion.ancla}>
                                            <SheetClose asChild>
                                                <a
                                                    href={seccion.ancla}
                                                    className={`${ENLACE} flex min-h-11 items-center rounded-lg text-cuerpo`}
                                                >
                                                    {seccion.texto}
                                                </a>
                                            </SheetClose>
                                        </li>
                                    ))}
                                {enlaces.map((enlace) => (
                                    <li key={enlace.texto}>
                                        <SheetClose asChild>
                                            <Link
                                                href={enlace.href}
                                                className={`${ENLACE} flex min-h-11 items-center rounded-lg text-cuerpo`}
                                            >
                                                {enlace.texto}
                                            </Link>
                                        </SheetClose>
                                    </li>
                                ))}
                            </ul>

                            <Button
                                asChild
                                variant="outline"
                                className="mt-2 rounded-full"
                            >
                                <Link href={acceso.href}>{acceso.texto}</Link>
                            </Button>

                            {conDemo && (
                                <SheetClose asChild>
                                    <Button asChild className="rounded-full">
                                        <a href="#demo">Solicitar demo</a>
                                    </Button>
                                </SheetClose>
                            )}
                        </SheetContent>
                    </Sheet>
                </div>
            </nav>
        </header>
    );
}
