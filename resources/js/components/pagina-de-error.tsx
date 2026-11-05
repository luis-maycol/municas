import { Link } from '@inertiajs/react';
import type { InicioDeCuenta } from '@/components/landing/barra-landing';
import LogoMuniCAS from '@/components/logo-municas';
import { Button } from '@/components/ui/button';
import { dashboard, home } from '@/routes';
import { show as perfilDelPostulante } from '@/routes/postulante/perfil';

/**
 * Lo que envía `App\Http\Responses\PaginaDeError`: nunca el mensaje técnico ni la traza.
 */
export type DatosDePaginaDeError = {
    codigo: number;
    titulo: string;
    explicacion: string;
    inicio: InicioDeCuenta;
};

/**
 * «Volver al inicio» lleva al inicio del tipo de cuenta, como «Ir a mi panel» de la landing
 * (FR-014): perfil del postulante, panel del personal o del Súper Admin; sin sesión, la portada.
 */
function destinoDeInicio(inicio: InicioDeCuenta) {
    if (inicio === 'postulante') {
        return perfilDelPostulante();
    }

    if (inicio === 'panel') {
        return dashboard();
    }

    return home();
}

/**
 * Página de error de MuniCAS (403, 404, 419, 429, 500 y 503) con docs/design.md 1.4.0: lienzo,
 * tarjeta blanca, logo, código, título, explicación en trato neutro y un único botón primario.
 */
export default function PaginaDeError({
    paginaDeError,
}: {
    paginaDeError: DatosDePaginaDeError;
}) {
    const { codigo, titulo, explicacion, inicio } = paginaDeError;

    return (
        <main className="flex min-h-screen flex-col items-center justify-center bg-background px-4 py-10 text-foreground">
            <div className="flex w-full max-w-[560px] flex-col items-center gap-6 rounded-xl border border-border bg-card px-6 py-10 text-center sm:px-10">
                <Link
                    href={home()}
                    className="rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <LogoMuniCAS />
                </Link>

                <div className="flex flex-col gap-2">
                    <p className="text-ayuda font-medium text-muted-foreground">
                        Error {codigo}
                    </p>
                    <h1 className="text-titulo-pagina font-bold">{titulo}</h1>
                    <p className="mx-auto max-w-[72ch] text-cuerpo text-muted-foreground">
                        {explicacion}
                    </p>
                </div>

                <Button asChild>
                    <Link href={destinoDeInicio(inicio)}>Volver al inicio</Link>
                </Button>
            </div>
        </main>
    );
}
