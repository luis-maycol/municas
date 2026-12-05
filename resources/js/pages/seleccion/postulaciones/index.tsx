import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import EstadoDeLaConvocatoria from '@/components/convocatorias/estado-convocatoria';
import { Campo, CLASE_SELECT } from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { finDePlazoCorto, formatearFechaHoraConSegundos } from '@/lib/fecha';
import { index as seleccion } from '@/routes/seleccion';
import { exportar, index, show } from '@/routes/seleccion/postulaciones';
import type {
    Bonificacion,
    FilaDeSeleccion,
    PropsDeLaLista,
} from '@/types/seleccion';

type Argumentos = { municipalidad: string; convocatoria: number };

const BONIFICACIONES: Record<Bonificacion, string> = {
    discapacidad: 'Persona con discapacidad',
    ffaa: 'Licenciado de las Fuerzas Armadas',
};

const CLASE_ENLACE =
    'rounded-sm font-mono font-semibold text-primary underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2';

function textoDeBonificaciones(bonificaciones: Bonificacion[]): string {
    return bonificaciones.length === 0
        ? 'Ninguna'
        : bonificaciones.map((tipo) => BONIFICACIONES[tipo]).join('; ');
}

function textoDeSustentos(sustentos: FilaDeSeleccion['sustentos']): string {
    const { total, verificados, en_verificacion, rechazados } = sustentos;

    if (total === 0) {
        return 'Sin sustentos';
    }

    return `${verificados} ${verificados === 1 ? 'verificado' : 'verificados'}, ${en_verificacion} en verificación, ${rechazados} ${rechazados === 1 ? 'rechazado' : 'rechazados'}`;
}

function Conteo({ conteo }: { conteo: PropsDeLaLista['conteo'] }) {
    return (
        <section
            aria-labelledby="titulo-del-conteo"
            className="grid gap-3 rounded-xl border border-border bg-card p-5"
        >
            <h2
                id="titulo-del-conteo"
                className="text-titulo-tarjeta font-semibold"
            >
                Postulaciones enviadas por puesto
            </h2>
            <dl className="grid gap-2">
                {conteo.puestos.map((puesto) => (
                    <div
                        key={puesto.id}
                        className="flex justify-between gap-4 border-b border-border pb-2"
                    >
                        <dt className="min-w-0 break-words">{puesto.cargo}</dt>
                        <dd className="font-semibold">{puesto.enviadas}</dd>
                    </div>
                ))}
                <div className="flex justify-between gap-4 font-semibold">
                    <dt>Total</dt>
                    <dd>{conteo.total}</dd>
                </div>
                <div className="flex justify-between gap-4 text-muted-foreground">
                    <dt>Retiradas (no se listan)</dt>
                    <dd>{conteo.retiradas}</dd>
                </div>
            </dl>
        </section>
    );
}

/** Formulario `GET`: los filtros quedan en la dirección y la paginación los conserva. */
function Filtros({
    argumentos,
    puestos,
    filtros,
}: {
    argumentos: Argumentos;
    puestos: PropsDeLaLista['conteo']['puestos'];
    filtros: PropsDeLaLista['filtros'];
}) {
    return (
        <Form
            // Los campos no están controlados: al cambiar los filtros se vuelven a crear.
            key={`${filtros.puesto}-${filtros.buscar}`}
            {...index.form(argumentos)}
            options={{ preserveScroll: true }}
            transform={(datos) =>
                Object.fromEntries(
                    Object.entries(datos).filter(([, valor]) => valor !== ''),
                )
            }
            className="grid gap-4 rounded-xl border border-border bg-card p-5 md:grid-cols-[repeat(2,minmax(0,1fr))_auto] md:items-end"
            aria-label="Filtrar postulaciones"
        >
            <Campo id="filtro-puesto" etiqueta="Puesto">
                {() => (
                    <select
                        id="filtro-puesto"
                        name="puesto"
                        defaultValue={filtros.puesto ?? ''}
                        className={CLASE_SELECT}
                    >
                        <option value="">Todos</option>
                        {puestos.map((puesto) => (
                            <option key={puesto.id} value={puesto.id}>
                                {puesto.cargo}
                            </option>
                        ))}
                    </select>
                )}
            </Campo>
            <Campo id="filtro-buscar" etiqueta="Buscar por DNI o nombre">
                {() => (
                    <Input
                        id="filtro-buscar"
                        name="buscar"
                        type="search"
                        maxLength={100}
                        defaultValue={filtros.buscar}
                    />
                )}
            </Campo>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" className="h-11">
                    Buscar
                </Button>
                {(filtros.puesto !== null || filtros.buscar !== '') && (
                    <Button asChild variant="outline" className="h-11">
                        <Link href={index(argumentos)}>Quitar filtros</Link>
                    </Button>
                )}
            </div>
        </Form>
    );
}

/** Descarga directa (no es una visita de Inertia). Lleva el filtro de puesto, no la búsqueda. */
function Exportacion({
    argumentos,
    puesto,
}: {
    argumentos: Argumentos;
    puesto: number | null;
}) {
    return (
        <div className="grid justify-items-start gap-2">
            <Button asChild variant="outline">
                <a
                    href={exportar.url(
                        argumentos,
                        puesto === null ? undefined : { query: { puesto } },
                    )}
                    aria-describedby="nota-de-exportacion"
                >
                    <Download aria-hidden="true" />
                    Exportar
                </a>
            </Button>
            <div
                id="nota-de-exportacion"
                className="text-ayuda text-muted-foreground"
            >
                <p>
                    {puesto === null
                        ? 'El archivo CSV incluye todas las postulaciones enviadas.'
                        : 'El archivo CSV incluye las postulaciones enviadas del puesto filtrado.'}{' '}
                    La búsqueda no se aplica al archivo.
                </p>
                <p>
                    Si abres el archivo en Excel, importa la columna DNI como
                    texto para conservar el cero inicial
                </p>
            </div>
        </div>
    );
}

function EnlaceAlExpediente({
    argumentos,
    fila,
}: {
    argumentos: Argumentos;
    fila: FilaDeSeleccion;
}) {
    return (
        <Link
            href={show({ ...argumentos, postulacion: fila.id })}
            className={CLASE_ENLACE}
        >
            <span className="sr-only">Abrir el expediente </span>
            {fila.codigo}
        </Link>
    );
}

/** Tarjetas apiladas en celular y tabla desde 1024 px, como las demás listas del panel. */
function Lista({
    argumentos,
    filas,
}: {
    argumentos: Argumentos;
    filas: FilaDeSeleccion[];
}) {
    return (
        <>
            <ul className="flex flex-col gap-3 lg:hidden">
                {filas.map((fila) => (
                    <li
                        key={fila.id}
                        className="grid min-w-0 gap-2 rounded-xl border border-border bg-card p-4"
                    >
                        <p className="font-semibold break-words">
                            {fila.nombres}
                        </p>
                        <dl className="grid gap-1 text-ayuda break-words">
                            {[
                                ['DNI', fila.dni],
                                ['Puesto', fila.puesto],
                                [
                                    'Último envío (hora de Lima)',
                                    `${formatearFechaHoraConSegundos(fila.ultimo_envio_en)} · versión ${fila.numero}`,
                                ],
                                [
                                    'Bonificaciones',
                                    textoDeBonificaciones(fila.bonificaciones),
                                ],
                                ['Sustentos', textoDeSustentos(fila.sustentos)],
                            ].map(([etiqueta, valor]) => (
                                <div key={etiqueta}>
                                    <dt className="inline text-muted-foreground">
                                        {etiqueta}:{' '}
                                    </dt>
                                    <dd className="inline">{valor}</dd>
                                </div>
                            ))}
                        </dl>
                        <p className="text-ayuda">
                            Expediente:{' '}
                            <EnlaceAlExpediente
                                argumentos={argumentos}
                                fila={fila}
                            />
                        </p>
                    </li>
                ))}
            </ul>

            <div className="hidden overflow-x-auto rounded-xl border border-border bg-card lg:block">
                <table className="w-full border-collapse text-celda">
                    <caption className="sr-only">
                        Postulaciones enviadas de la convocatoria
                    </caption>
                    <thead>
                        <tr className="border-b border-border bg-muted text-left text-ayuda font-semibold text-muted-foreground">
                            {[
                                'Código',
                                'DNI',
                                'Nombres',
                                'Puesto',
                                'Último envío (hora de Lima)',
                                'Bonificaciones',
                                'Sustentos',
                            ].map((titulo) => (
                                <th
                                    key={titulo}
                                    scope="col"
                                    className="px-4 py-3"
                                >
                                    {titulo}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {filas.map((fila) => (
                            <tr
                                key={fila.id}
                                className="border-b border-border last:border-b-0"
                            >
                                <th
                                    scope="row"
                                    className="px-4 py-3.5 text-left font-normal whitespace-nowrap"
                                >
                                    <EnlaceAlExpediente
                                        argumentos={argumentos}
                                        fila={fila}
                                    />
                                </th>
                                <td className="px-4 py-3.5 font-mono">
                                    {fila.dni}
                                </td>
                                <td className="px-4 py-3.5">{fila.nombres}</td>
                                <td className="px-4 py-3.5">{fila.puesto}</td>
                                <td className="px-4 py-3.5">
                                    {formatearFechaHoraConSegundos(
                                        fila.ultimo_envio_en,
                                    )}
                                    <span className="block text-muted-foreground">
                                        Versión {fila.numero}
                                    </span>
                                </td>
                                <td className="px-4 py-3.5">
                                    {textoDeBonificaciones(fila.bonificaciones)}
                                </td>
                                <td className="px-4 py-3.5">
                                    {textoDeSustentos(fila.sustentos)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

/**
 * Postulaciones de una convocatoria (FR-029 a FR-033): antes del cierre, solo el conteo; después,
 * filtros, tabla y exportación. Qué se puede ver lo decide el servidor (`cerrada`).
 */
export default function PostulacionesDeSeleccion({
    convocatoria,
    cerrada,
    conteo,
    postulaciones,
    filtros,
}: PropsDeLaLista) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };
    const hayFiltros = filtros.puesto !== null || filtros.buscar !== '';

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: convocatoria.codigo, href: index(argumentos) },
        ],
    });

    return (
        <>
            <Head title={`Postulaciones · ${convocatoria.codigo}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="grid justify-items-start gap-2">
                    <h1 className="text-titulo-pagina font-bold">
                        Postulaciones
                    </h1>
                    <p className="font-mono font-semibold break-words">
                        {convocatoria.codigo}
                    </p>
                    <EstadoDeLaConvocatoria
                        estado={convocatoria.estado_efectivo}
                        etiqueta={convocatoria.estado_etiqueta}
                    />
                    {convocatoria.postulacion_cierre_en && (
                        <p className="text-ayuda text-muted-foreground">
                            Cierre (hora de Lima):{' '}
                            {finDePlazoCorto(
                                convocatoria.postulacion_cierre_en,
                            )}
                        </p>
                    )}
                </header>

                {!cerrada && (
                    <p className="rounded-xl border border-border bg-muted p-5">
                        Los expedientes se muestran desde el cierre. Por ahora
                        solo se ve el número de postulaciones enviadas.
                    </p>
                )}

                <Conteo conteo={conteo} />

                {cerrada && postulaciones && (
                    <>
                        <Filtros
                            argumentos={argumentos}
                            puestos={conteo.puestos}
                            filtros={filtros}
                        />
                        <Exportacion
                            argumentos={argumentos}
                            puesto={filtros.puesto}
                        />

                        <p role="status" className="text-ayuda font-semibold">
                            {postulaciones.total === 1
                                ? '1 resultado'
                                : `${postulaciones.total} resultados`}
                            {postulaciones.last_page > 1 &&
                                ` · página ${postulaciones.current_page} de ${postulaciones.last_page}`}
                        </p>

                        {postulaciones.data.length === 0 ? (
                            <p className="rounded-xl border border-border bg-card p-5 text-muted-foreground">
                                {hayFiltros
                                    ? 'Ninguna postulación coincide con los filtros.'
                                    : 'No se envió ninguna postulación.'}
                            </p>
                        ) : (
                            <Lista
                                argumentos={argumentos}
                                filas={postulaciones.data}
                            />
                        )}

                        {(postulaciones.prev_page_url ||
                            postulaciones.next_page_url) && (
                            <nav
                                aria-label="Paginación"
                                className="flex justify-between gap-2"
                            >
                                {postulaciones.prev_page_url ? (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={postulaciones.prev_page_url}
                                        >
                                            Anterior
                                        </Link>
                                    </Button>
                                ) : (
                                    <span />
                                )}
                                {postulaciones.next_page_url && (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={postulaciones.next_page_url}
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
