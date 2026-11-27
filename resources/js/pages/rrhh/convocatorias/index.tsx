import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import EstadoDeLaConvocatoria from '@/components/convocatorias/estado-convocatoria';
import { Button } from '@/components/ui/button';
import { formatearFechaHora } from '@/lib/fecha';
import { create, index, show } from '@/routes/rrhh/convocatorias';
import type { ResumenDeConvocatoria } from '@/types/convocatorias';

type Paginado<T> = {
    data: T[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    convocatorias: Paginado<ResumenDeConvocatoria>;
};

const MOTIVO_SOLO_LECTURA = 'motivo-solo-lectura';

function Cierre({ convocatoria }: { convocatoria: ResumenDeConvocatoria }) {
    return convocatoria.postulacion_cierre_en ? (
        <>{formatearFechaHora(convocatoria.postulacion_cierre_en)}</>
    ) : (
        <span className="text-muted-foreground">Sin cronograma</span>
    );
}

/**
 * Convocatorias de la municipalidad con su estado efectivo (FR-017, FR-018a): tarjetas
 * apiladas en celular y tabla desde 1024 px.
 */
export default function ListaDeConvocatorias({ convocatorias }: Props) {
    const { municipalidadSlug, municipalidadEstado } = usePage().props;
    const slug = municipalidadSlug ?? '';
    const suspendida = municipalidadEstado === 'suspendida';

    setLayoutProps({
        breadcrumbs: [{ title: 'Convocatorias', href: index(slug) }],
    });

    const botonCrear = suspendida ? (
        <Button
            disabled
            className="w-full sm:w-auto"
            aria-describedby={MOTIVO_SOLO_LECTURA}
        >
            <Plus aria-hidden="true" />
            Crear convocatoria
        </Button>
    ) : (
        <Button asChild className="w-full sm:w-auto">
            <Link href={create(slug)}>
                <Plus aria-hidden="true" />
                Crear convocatoria
            </Link>
        </Button>
    );

    return (
        <>
            <Head title="Convocatorias" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="text-titulo-pagina font-bold">
                            Convocatorias
                        </h1>
                        <p className="text-cuerpo text-muted-foreground">
                            Procesos CAS de la municipalidad, del borrador a la
                            publicación.
                        </p>
                        {suspendida && (
                            <p
                                id={MOTIVO_SOLO_LECTURA}
                                className="text-ayuda font-medium text-warning"
                            >
                                Las acciones están deshabilitadas: la
                                municipalidad está suspendida y solo se permite
                                consultar.
                            </p>
                        )}
                    </div>
                    {convocatorias.data.length > 0 && botonCrear}
                </header>

                {convocatorias.data.length === 0 ? (
                    <div className="flex flex-col items-start gap-4 rounded-xl border border-border bg-card p-8">
                        <p className="text-cuerpo text-muted-foreground">
                            Aún no hay convocatorias. La primera se crea como
                            borrador: nadie fuera de la municipalidad la verá
                            hasta que se publique.
                        </p>
                        {botonCrear}
                    </div>
                ) : (
                    <>
                        <ul className="flex flex-col gap-3 lg:hidden">
                            {convocatorias.data.map((convocatoria) => (
                                <li
                                    key={convocatoria.id}
                                    className="min-w-0 rounded-xl border border-border bg-card p-4"
                                >
                                    <Link
                                        href={show({
                                            municipalidad: slug,
                                            convocatoria: convocatoria.id,
                                        })}
                                        className="font-mono font-semibold break-words text-primary underline-offset-4 hover:underline"
                                    >
                                        {convocatoria.codigo}
                                    </Link>
                                    <div className="mt-3 flex flex-wrap items-center gap-2 text-celda">
                                        <EstadoDeLaConvocatoria
                                            estado={
                                                convocatoria.estado_efectivo
                                            }
                                            etiqueta={
                                                convocatoria.estado_etiqueta
                                            }
                                        />
                                        <span className="text-muted-foreground">
                                            {convocatoria.puestos_count === 1
                                                ? '1 puesto'
                                                : `${convocatoria.puestos_count} puestos`}
                                        </span>
                                    </div>
                                    <p className="mt-2 text-ayuda text-muted-foreground">
                                        Cierre:{' '}
                                        <Cierre convocatoria={convocatoria} />
                                    </p>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden overflow-x-auto rounded-xl border border-border bg-card lg:block">
                            <table className="w-full border-collapse text-celda">
                                <caption className="sr-only">
                                    Convocatorias de la municipalidad
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted text-left text-ayuda font-semibold text-muted-foreground">
                                        <th scope="col" className="px-4 py-3">
                                            Código
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Estado
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Puestos
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Cierre de postulación (hora de Lima)
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {convocatorias.data.map((convocatoria) => (
                                        <tr
                                            key={convocatoria.id}
                                            className="border-b border-border last:border-b-0"
                                        >
                                            <th
                                                scope="row"
                                                className="px-4 py-3.5 text-left font-normal"
                                            >
                                                <Link
                                                    href={show({
                                                        municipalidad: slug,
                                                        convocatoria:
                                                            convocatoria.id,
                                                    })}
                                                    className="font-mono font-semibold text-primary underline-offset-4 hover:underline"
                                                >
                                                    {convocatoria.codigo}
                                                </Link>
                                            </th>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                <EstadoDeLaConvocatoria
                                                    estado={
                                                        convocatoria.estado_efectivo
                                                    }
                                                    etiqueta={
                                                        convocatoria.estado_etiqueta
                                                    }
                                                />
                                            </td>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {convocatoria.puestos_count}
                                            </td>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                <Cierre
                                                    convocatoria={convocatoria}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {(convocatorias.prev_page_url ||
                            convocatorias.next_page_url) && (
                            <nav
                                aria-label="Paginación"
                                className="flex justify-between gap-2"
                            >
                                {convocatorias.prev_page_url ? (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={convocatorias.prev_page_url}
                                        >
                                            Anterior
                                        </Link>
                                    </Button>
                                ) : (
                                    <span />
                                )}
                                {convocatorias.next_page_url && (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={convocatorias.next_page_url}
                                        >
                                            Siguiente
                                        </Link>
                                    </Button>
                                )}
                            </nav>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
