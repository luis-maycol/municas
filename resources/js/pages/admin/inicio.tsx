import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import EstadoMunicipalidad from '@/components/estado-municipalidad';
import { Paginacion } from '@/components/resolucion-de-solicitud';
import type { Paginado } from '@/components/resolucion-de-solicitud';
import { Button } from '@/components/ui/button';
import { formatearSoles } from '@/lib/moneda';
import { cn } from '@/lib/utils';
import { inicio } from '@/routes/admin';
import { index as cambiosDePlan } from '@/routes/admin/cambios-plan';
import { index as correcciones } from '@/routes/admin/correcciones';
import { index as demos } from '@/routes/admin/demos';
import { index as eliminaciones } from '@/routes/admin/eliminaciones';
import { show } from '@/routes/admin/municipalidades';
import { index as planes } from '@/routes/admin/planes';
import type { RouteDefinition } from '@/wayfinder';

type Indicadores = {
    activas: number;
    suspendidas: number;
    de_baja: number;
    postulaciones_mes: number;
    pendientes: {
        correcciones: number;
        eliminaciones: number;
        cambios_plan: number;
        demos: number;
    };
    ingreso_anual_estimado_centimos: number;
    distribucion: { plan: string; municipalidades: number }[];
};

type FilaDeMunicipalidad = {
    id: number;
    razon_social: string;
    slug: string;
    tipo_etiqueta: string;
    plan: string;
    periodo_etiqueta: string;
    estado: string;
    estado_etiqueta: string;
    usuarios: number;
    max_usuarios: number;
    convocatorias_activas: number;
    max_convocatorias_activas: number;
};

type Props = {
    indicadores: Indicadores;
    municipalidades: Paginado<FilaDeMunicipalidad>;
};

function municipalidadesEnTexto(cantidad: number): string {
    return cantidad === 1 ? '1 municipalidad' : `${cantidad} municipalidades`;
}

/**
 * Tarjeta de cifra con un tinte de `docs/design.md` (agrupa; no comunica estado).
 */
function TarjetaDeIndicador({
    titulo,
    cifra,
    tinte,
    children,
}: {
    titulo: string;
    cifra: number;
    tinte: string;
    children?: ReactNode;
}) {
    return (
        <section
            aria-label={titulo}
            className={cn('flex flex-col gap-3 rounded-2xl p-6', tinte)}
        >
            <h2 className="text-etiqueta font-semibold">{titulo}</h2>
            <p className="text-titulo-pagina font-bold">{cifra}</p>
            {children}
        </section>
    );
}

/**
 * Pendientes por tipo; cada fila lleva a su lista filtrada por pendientes (US5 escenario 3).
 */
function PendientesPorTipo({
    pendientes,
}: {
    pendientes: Indicadores['pendientes'];
}) {
    const tipos: {
        etiqueta: string;
        cantidad: number;
        destino: RouteDefinition<'get'>;
    }[] = [
        {
            etiqueta: 'Correcciones de identidad',
            cantidad: pendientes.correcciones,
            destino: correcciones(),
        },
        {
            etiqueta: 'Eliminaciones de cuenta',
            cantidad: pendientes.eliminaciones,
            destino: eliminaciones(),
        },
        {
            etiqueta: 'Cambios de plan',
            cantidad: pendientes.cambios_plan,
            destino: cambiosDePlan({ query: { estado: 'pendiente' } }),
        },
        {
            etiqueta: 'Solicitudes de demo',
            cantidad: pendientes.demos,
            destino: demos({ query: { estado: 'pendiente' } }),
        },
    ];

    return (
        <ul className="flex flex-col">
            {tipos.map(({ etiqueta, cantidad, destino }) => (
                <li key={etiqueta}>
                    <Link
                        href={destino}
                        className="flex min-h-11 items-center justify-between gap-3 rounded-md px-1 text-celda underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <span>{etiqueta}</span>
                        <span className="flex items-center gap-1 font-semibold">
                            {cantidad}
                            <span className="sr-only"> pendientes</span>
                            <ChevronRight
                                aria-hidden="true"
                                className="size-4"
                            />
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

function PlanesContratados({ indicadores }: { indicadores: Indicadores }) {
    const mayor = Math.max(
        1,
        ...indicadores.distribucion.map(
            ({ municipalidades }) => municipalidades,
        ),
    );

    return (
        <section
            aria-labelledby="planes-contratados"
            className="flex flex-col gap-4 rounded-2xl border border-border bg-card p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2
                    id="planes-contratados"
                    className="text-titulo-tarjeta font-semibold"
                >
                    Planes contratados
                </h2>
                <Link
                    href={planes()}
                    className="text-etiqueta font-semibold text-primary underline-offset-4 hover:underline"
                >
                    Ver planes
                </Link>
            </div>

            <div>
                <p className="text-titulo-pagina font-bold">
                    {formatearSoles(
                        indicadores.ingreso_anual_estimado_centimos,
                    )}
                </p>
                <p className="text-ayuda text-muted-foreground">
                    Ingreso anual estimado (incluye IGV): suma del precio
                    pactado de las municipalidades activas, anualizado según su
                    periodo.
                </p>
            </div>

            {indicadores.distribucion.length === 0 ? (
                <p className="text-ayuda text-muted-foreground">
                    Aún no hay planes registrados.
                </p>
            ) : (
                <ul
                    aria-label="Municipalidades activas por plan"
                    className="flex flex-col divide-y divide-border"
                >
                    {indicadores.distribucion.map(
                        ({ plan, municipalidades }) => (
                            <li key={plan} className="flex flex-col gap-2 py-3">
                                <div className="flex justify-between gap-3 text-celda">
                                    <span>{plan}</span>
                                    <span className="font-semibold">
                                        {municipalidadesEnTexto(
                                            municipalidades,
                                        )}
                                    </span>
                                </div>
                                <div
                                    aria-hidden="true"
                                    className="h-2 rounded-full bg-muted"
                                >
                                    <div
                                        className="h-2 rounded-full bg-primary"
                                        style={{
                                            width: `${(municipalidades / mayor) * 100}%`,
                                        }}
                                    />
                                </div>
                            </li>
                        ),
                    )}
                </ul>
            )}
        </section>
    );
}

function TablaDeMunicipalidades({
    municipalidades,
}: {
    municipalidades: Paginado<FilaDeMunicipalidad>;
}) {
    return (
        <section
            aria-labelledby="tabla-municipalidades"
            className="flex flex-col gap-4"
        >
            <h2
                id="tabla-municipalidades"
                className="text-titulo-tarjeta font-semibold"
            >
                Municipalidades
            </h2>

            {municipalidades.data.length === 0 ? (
                <div className="rounded-2xl border border-border bg-card p-8">
                    <p className="text-ayuda text-muted-foreground">
                        Aún no hay municipalidades registradas.
                    </p>
                </div>
            ) : (
                <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                    <table className="w-full min-w-[720px] border-collapse text-celda">
                        <caption className="sr-only">
                            Municipalidades con su plan, periodo, estado y uso
                        </caption>
                        <thead>
                            <tr className="border-b border-border bg-muted text-left text-ayuda font-semibold text-muted-foreground">
                                <th scope="col" className="px-4 py-3">
                                    Municipalidad
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    Plan
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    Usuarios
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    Convocatorias activas
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    Estado
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    <span className="sr-only">Acciones</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {municipalidades.data.map((municipalidad) => (
                                <tr
                                    key={municipalidad.id}
                                    className="border-b border-border last:border-b-0"
                                >
                                    <th
                                        scope="row"
                                        className="px-4 py-3.5 text-left font-normal"
                                    >
                                        <span className="block font-semibold">
                                            {municipalidad.razon_social}
                                        </span>
                                        <span className="text-ayuda text-muted-foreground">
                                            {municipalidad.tipo_etiqueta} ·{' '}
                                            <span className="font-mono">
                                                {municipalidad.slug}
                                            </span>
                                        </span>
                                    </th>
                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                        <span className="block">
                                            {municipalidad.plan}
                                        </span>
                                        <span className="text-ayuda text-muted-foreground">
                                            {municipalidad.periodo_etiqueta}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                        {municipalidad.usuarios} de{' '}
                                        {municipalidad.max_usuarios}
                                    </td>
                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                        {municipalidad.convocatorias_activas} de{' '}
                                        {
                                            municipalidad.max_convocatorias_activas
                                        }
                                    </td>
                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                        <EstadoMunicipalidad
                                            estado={municipalidad.estado}
                                            etiqueta={
                                                municipalidad.estado_etiqueta
                                            }
                                        />
                                    </td>
                                    <td className="px-4 py-3.5 text-right">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={show(municipalidad.slug)}
                                            >
                                                Ver
                                                <span className="sr-only">
                                                    {' '}
                                                    {municipalidad.razon_social}
                                                </span>
                                            </Link>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <Paginacion pagina={municipalidades} />
        </section>
    );
}

export default function Resumen({ indicadores, municipalidades }: Props) {
    const { pendientes } = indicadores;
    const totalPendientes =
        pendientes.correcciones +
        pendientes.eliminaciones +
        pendientes.cambios_plan +
        pendientes.demos;

    return (
        <>
            <Head title="Resumen" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">Resumen</h1>
                    <p className="max-w-[72ch] text-cuerpo text-muted-foreground">
                        La plataforma de un vistazo: uso de las municipalidades
                        y lo que requiere atención. Solo se muestran cifras
                        agregadas y datos de las entidades.
                    </p>
                </header>

                <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                    <TarjetaDeIndicador
                        titulo="Municipalidades activas"
                        cifra={indicadores.activas}
                        tinte="bg-primary-soft"
                    >
                        <p className="text-ayuda">
                            {indicadores.suspendidas}{' '}
                            {indicadores.suspendidas === 1
                                ? 'suspendida'
                                : 'suspendidas'}{' '}
                            · {indicadores.de_baja} de baja
                        </p>
                    </TarjetaDeIndicador>
                    <TarjetaDeIndicador
                        titulo="Postulaciones del mes"
                        cifra={indicadores.postulaciones_mes}
                        tinte="bg-tinte-gris"
                    >
                        <p className="text-ayuda">
                            Mes calendario en hora de Lima.
                        </p>
                    </TarjetaDeIndicador>
                    <TarjetaDeIndicador
                        titulo="Solicitudes pendientes"
                        cifra={totalPendientes}
                        tinte="bg-tinte-ambar md:col-span-2 xl:col-span-1"
                    >
                        <PendientesPorTipo pendientes={pendientes} />
                    </TarjetaDeIndicador>
                </div>

                <PlanesContratados indicadores={indicadores} />

                <TablaDeMunicipalidades municipalidades={municipalidades} />
            </div>
        </>
    );
}

Resumen.layout = {
    breadcrumbs: [{ title: 'Resumen', href: inicio() }],
};
