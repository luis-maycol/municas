import { Head, Link } from '@inertiajs/react';
import Filtros from '@/components/portal/filtros';
import TarjetaConvocatoria, {
    TablaDeConvocatorias,
} from '@/components/portal/tarjeta-convocatoria';
import { Button } from '@/components/ui/button';
import portal from '@/routes/portal';
import type {
    FiltrosDelPortal,
    OpcionesDelPortal,
    PaginaDeConvocatorias,
} from '@/types/portal';

type Props = {
    convocatorias: PaginaDeConvocatorias;
    filtros: FiltrosDelPortal;
    opciones: OpcionesDelPortal;
    hora_servidor: string;
};

/**
 * Consulta con los filtros aplicados y otra página (FR-030).
 */
function consultaDe(filtros: FiltrosDelPortal, pagina: number) {
    return {
        query: {
            ...Object.fromEntries(
                Object.entries(filtros).filter(([, valor]) => valor !== null),
            ),
            ...(pagina > 1 ? { page: pagina } : {}),
        },
    };
}

/**
 * Catálogo público de convocatorias (`/convocatorias`, US3, FR-029, FR-030): filtros, tarjetas
 * apiladas en celular y tabla desde 1024 px, de 20 en 20. Sin sesión y con tuteo.
 */
export default function PortalIndex({
    convocatorias,
    filtros,
    opciones,
}: Props) {
    const { data, current_page, last_page, total } = convocatorias;

    return (
        <>
            <Head title="Convocatorias CAS" />

            <header className="mb-6 grid gap-2">
                <h1 className="text-titulo-pagina font-bold tracking-tight">
                    Convocatorias CAS de las municipalidades
                </h1>
                <p className="max-w-[72ch] text-cuerpo text-muted-foreground">
                    Encuentra las convocatorias de las municipalidades que usan
                    MuniCAS. Filtra por provincia, estado o cargo y abre cada
                    una para ver sus puestos, requisitos, cronograma y bases.
                </p>
            </header>

            <Filtros filtros={filtros} opciones={opciones} />

            <section aria-labelledby="resultados" className="mt-8 grid gap-4">
                <h2 id="resultados" className="text-etiqueta font-semibold">
                    {total === 1 ? '1 convocatoria' : `${total} convocatorias`}
                    {last_page > 1 &&
                        ` · página ${current_page} de ${last_page}`}
                </h2>

                {data.length === 0 ? (
                    <div className="grid justify-items-start gap-3 rounded-xl border border-border bg-card p-6">
                        <p className="text-cuerpo">
                            No encontramos convocatorias con esos filtros.
                        </p>
                        <Button asChild variant="outline" className="h-11">
                            <Link href={portal.index()}>
                                Ver todas las convocatorias
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <ul className="grid gap-4 lg:hidden">
                            {data.map((convocatoria) => (
                                <li key={convocatoria.id}>
                                    <TarjetaConvocatoria
                                        convocatoria={convocatoria}
                                    />
                                </li>
                            ))}
                        </ul>

                        <div className="hidden lg:block">
                            <TablaDeConvocatorias convocatorias={data} />
                        </div>
                    </>
                )}

                {last_page > 1 && (
                    <nav
                        aria-label="Páginas de resultados"
                        className="flex flex-wrap items-center justify-between gap-3"
                    >
                        {current_page > 1 ? (
                            <Button asChild variant="outline" className="h-11">
                                <Link
                                    href={portal.index(
                                        consultaDe(filtros, current_page - 1),
                                    )}
                                    rel="prev"
                                >
                                    Página anterior
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        {current_page < last_page && (
                            <Button asChild variant="outline" className="h-11">
                                <Link
                                    href={portal.index(
                                        consultaDe(filtros, current_page + 1),
                                    )}
                                    rel="next"
                                >
                                    Página siguiente
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </section>
        </>
    );
}
