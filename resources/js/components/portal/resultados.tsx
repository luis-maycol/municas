import { Link } from '@inertiajs/react';
import TarjetaConvocatoria, {
    TablaDeConvocatorias,
} from '@/components/portal/tarjeta-convocatoria';
import { Button } from '@/components/ui/button';
import type { FiltrosDelPortal, PaginaDeConvocatorias } from '@/types/portal';
import type { RouteDefinition, RouteQueryOptions } from '@/wayfinder';

/**
 * Consulta con los filtros aplicados y otra página (FR-030).
 */
export function consultaDe(
    filtros: FiltrosDelPortal,
    pagina: number,
): RouteQueryOptions {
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
 * Resultados del catálogo (FR-029, R-80): el total, tarjetas apiladas en celular y tabla desde
 * 1024 px, el estado vacío y la paginación con los filtros. Sin filtros, el estado vacío dice que
 * aún no hay convocatorias; con filtros, ofrece volver a verlas todas. Lo usan el portal y la
 * página de cada municipalidad, cada uno con su ruta.
 */
export default function Resultados({
    convocatorias,
    filtros,
    rutaDe,
}: {
    convocatorias: PaginaDeConvocatorias;
    filtros: FiltrosDelPortal;
    rutaDe: (opciones?: RouteQueryOptions) => RouteDefinition<'get'>;
}) {
    const { data, current_page, last_page, total } = convocatorias;
    const hayFiltros = Object.values(filtros).some((valor) => valor !== null);

    return (
        <section aria-labelledby="resultados" className="mt-8 grid gap-4">
            <h2 id="resultados" className="text-etiqueta font-semibold">
                {total === 1 ? '1 convocatoria' : `${total} convocatorias`}
                {last_page > 1 && ` · página ${current_page} de ${last_page}`}
            </h2>

            {data.length === 0 ? (
                <div className="grid justify-items-start gap-3 rounded-xl border border-border bg-card p-6">
                    {hayFiltros ? (
                        <>
                            <p className="text-cuerpo">
                                No encontramos convocatorias con esos filtros.
                            </p>
                            <Button asChild variant="outline" className="h-11">
                                <Link href={rutaDe()}>
                                    Ver todas las convocatorias
                                </Link>
                            </Button>
                        </>
                    ) : (
                        <p className="text-cuerpo">
                            Todavía no hay convocatorias publicadas.
                        </p>
                    )}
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
                                href={rutaDe(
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
                                href={rutaDe(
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
    );
}
