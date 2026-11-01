import { Head, Link } from '@inertiajs/react';
import type { MetricasDeUso } from '@/components/consumo-del-plan';
import ConsumoDelPlan from '@/components/consumo-del-plan';
import EstadoMunicipalidad from '@/components/estado-municipalidad';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/metricas';
import { show } from '@/routes/admin/municipalidades';

type FilaDeMetricas = {
    id: number;
    razon_social: string;
    slug: string;
    estado: string;
    estado_etiqueta: string;
    metricas: MetricasDeUso;
};

type Pagina = {
    data: FilaDeMetricas[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function Metricas({
    municipalidades,
}: {
    municipalidades: Pagina;
}) {
    return (
        <>
            <Head title="Métricas de uso" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Métricas de uso
                    </h1>
                    <p className="max-w-[72ch] text-cuerpo text-muted-foreground">
                        Consumo de cada municipalidad frente a su plan. Solo se
                        muestran conteos; los datos de postulantes y los
                        expedientes no se consultan desde aquí.
                    </p>
                </header>

                {municipalidades.data.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="text-ayuda text-muted-foreground">
                            Aún no hay municipalidades registradas.
                        </p>
                    </div>
                ) : (
                    <ul className="grid gap-5 lg:grid-cols-2">
                        {municipalidades.data.map((municipalidad) => (
                            <li
                                key={municipalidad.id}
                                className="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-6"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0 space-y-1">
                                        <h2 className="text-titulo-tarjeta font-semibold break-words">
                                            {municipalidad.razon_social}
                                        </h2>
                                        <p className="text-ayuda text-muted-foreground">
                                            Plan{' '}
                                            {municipalidad.metricas.plan.nombre}
                                        </p>
                                    </div>
                                    <EstadoMunicipalidad
                                        estado={municipalidad.estado}
                                        etiqueta={municipalidad.estado_etiqueta}
                                    />
                                </div>

                                <ConsumoDelPlan
                                    metricas={municipalidad.metricas}
                                />

                                <div>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={show(municipalidad.slug)}>
                                            Ver municipalidad
                                            <span className="sr-only">
                                                {' '}
                                                {municipalidad.razon_social}
                                            </span>
                                        </Link>
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {(municipalidades.prev_page_url ||
                    municipalidades.next_page_url) && (
                    <nav
                        aria-label="Paginación"
                        className="flex items-center justify-between gap-3"
                    >
                        {municipalidades.prev_page_url ? (
                            <Button variant="outline" asChild>
                                <Link href={municipalidades.prev_page_url}>
                                    Anterior
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        {municipalidades.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={municipalidades.next_page_url}>
                                    Siguiente
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

Metricas.layout = {
    breadcrumbs: [{ title: 'Métricas de uso', href: index() }],
};
