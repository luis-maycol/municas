import { Head, Link, setLayoutProps } from '@inertiajs/react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
} from '@/components/municipalidad-formulario';
import { Paginacion } from '@/components/resolucion-de-solicitud';
import type { Paginado } from '@/components/resolucion-de-solicitud';
import { Badge } from '@/components/ui/badge';
import { formatearFechaHora } from '@/lib/fecha';
import { cn } from '@/lib/utils';
import { anonimizar, index, update } from '@/routes/admin/demos';

type Estado = 'pendiente' | 'atendida' | 'descartada';
type Filtro = Estado | 'todas';

type Solicitud = {
    id: number;
    municipalidad_declarada: string;
    nombre: string | null;
    cargo: string | null;
    correo: string | null;
    celular: string | null;
    mensaje: string | null;
    recibida_en: string;
    estado: Estado;
    estado_etiqueta: string;
    atendida_por: string | null;
    atendida_en: string | null;
    nota: string | null;
    anonimizada: boolean;
    anonimizada_en: string | null;
};

type Props = {
    estado: Filtro;
    solicitudes: Paginado<Solicitud>;
};

const FILTROS: { valor: Filtro; etiqueta: string }[] = [
    { valor: 'pendiente', etiqueta: 'Pendientes' },
    { valor: 'atendida', etiqueta: 'Atendidas' },
    { valor: 'descartada', etiqueta: 'Descartadas' },
    { valor: 'todas', etiqueta: 'Todas' },
];

const VACIO: Record<Filtro, string> = {
    pendiente: 'No hay solicitudes de demo pendientes.',
    atendida: 'No hay solicitudes de demo atendidas.',
    descartada: 'No hay solicitudes de demo descartadas.',
    todas: 'Aún no llegan solicitudes de demo.',
};

const VARIANTE_DEL_ESTADO = {
    pendiente: 'outline',
    atendida: 'secondary',
    descartada: 'destructive',
} as const;

function FiltroDeEstado({ actual }: { actual: Filtro }) {
    return (
        <nav aria-label="Filtrar por estado">
            <ul className="flex flex-wrap gap-2">
                {FILTROS.map(({ valor, etiqueta }) => (
                    <li key={valor}>
                        <Link
                            href={index({ query: { estado: valor } })}
                            aria-current={valor === actual ? 'page' : undefined}
                            className={cn(
                                'inline-flex min-h-11 items-center rounded-full border px-4 text-etiqueta font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none',
                                valor === actual
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card text-foreground hover:bg-muted',
                            )}
                        >
                            {etiqueta}
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

function Insignias({ solicitud }: { solicitud: Solicitud }) {
    return (
        <span className="flex flex-wrap gap-1.5">
            <Badge
                variant={VARIANTE_DEL_ESTADO[solicitud.estado]}
                className="h-6 rounded-full px-2.5"
            >
                {solicitud.estado_etiqueta}
            </Badge>
            {solicitud.anonimizada && (
                <Badge variant="outline" className="h-6 rounded-full px-2.5">
                    Anonimizada
                </Badge>
            )}
        </span>
    );
}

/**
 * Texto libre del solicitante o de la nota: se muestra como texto plano (React escapa el
 * HTML) y respeta los saltos de línea.
 */
function TextoPlano({ texto }: { texto: string }) {
    return <span className="break-words whitespace-pre-line">{texto}</span>;
}

function Contacto({ solicitud }: { solicitud: Solicitud }) {
    if (solicitud.anonimizada) {
        return (
            <p className="text-ayuda text-muted-foreground">
                Datos de contacto anonimizados
                {solicitud.anonimizada_en &&
                    ` el ${formatearFechaHora(solicitud.anonimizada_en)}`}
                .
            </p>
        );
    }

    return (
        <div className="grid gap-0.5">
            <p className="font-semibold break-words">{solicitud.nombre}</p>
            <p className="text-ayuda break-words text-muted-foreground">
                {solicitud.cargo}
            </p>
            {solicitud.correo && (
                <a
                    href={`mailto:${solicitud.correo}`}
                    className="text-celda break-all text-primary underline underline-offset-4 focus-visible:rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    {solicitud.correo}
                </a>
            )}
            {solicitud.celular && (
                <p className="font-mono text-celda">{solicitud.celular}</p>
            )}
        </div>
    );
}

function Acciones({ solicitud }: { solicitud: Solicitud }) {
    const quien = solicitud.municipalidad_declarada;

    return (
        <div className="flex flex-wrap gap-2">
            {solicitud.estado === 'pendiente' && (
                <>
                    <DialogoDeAccion
                        disparador="Atender"
                        titulo={`¿Marcar como atendida la solicitud de ${quien}?`}
                        descripcion="Queda registrada como atendida, con la fecha y quién la atendió."
                        accion={update.form(solicitud.id)}
                        etiquetaConfirmar="Marcar como atendida"
                        camposConError={['nota']}
                    >
                        {(errores) => (
                            <>
                                <input
                                    type="hidden"
                                    name="decision"
                                    value="atender"
                                />
                                <Campo
                                    id={`nota-${solicitud.id}`}
                                    etiqueta="Nota (opcional)"
                                    ayuda="Hasta 1000 caracteres. Solo la ve el Súper Admin."
                                    error={errores.nota}
                                >
                                    {(describedBy) => (
                                        <textarea
                                            id={`nota-${solicitud.id}`}
                                            name="nota"
                                            maxLength={1000}
                                            rows={4}
                                            className={CLASE_AREA_DE_TEXTO}
                                            aria-invalid={
                                                errores.nota ? true : undefined
                                            }
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                            </>
                        )}
                    </DialogoDeAccion>

                    <DialogoDeAccion
                        disparador="Descartar como spam"
                        titulo={`¿Descartar como spam la solicitud de ${quien}?`}
                        descripcion={
                            <>
                                <strong>No se puede deshacer.</strong> La
                                solicitud pasa a «Descartada» y se borran el
                                nombre, el cargo, el correo, el celular y el
                                mensaje.
                            </>
                        }
                        accion={update.form(solicitud.id)}
                        etiquetaConfirmar="Descartar y anonimizar"
                        peligro
                    >
                        <input
                            type="hidden"
                            name="decision"
                            value="descartar"
                        />
                    </DialogoDeAccion>
                </>
            )}

            {!solicitud.anonimizada && (
                <DialogoDeAccion
                    disparador="Anonimizar"
                    titulo={`¿Anonimizar la solicitud de ${quien}?`}
                    descripcion={
                        <>
                            <strong>No se puede deshacer.</strong> Se borran el
                            nombre, el cargo, el correo, el celular y el
                            mensaje. Se conservan la municipalidad declarada,
                            las fechas, el estado y la nota.
                        </>
                    }
                    accion={anonimizar.form(solicitud.id)}
                    etiquetaConfirmar="Anonimizar"
                    peligro
                />
            )}
        </div>
    );
}

function Fechas({ solicitud }: { solicitud: Solicitud }) {
    return (
        <dl className="grid gap-1 text-celda">
            <div>
                <dt className="inline text-muted-foreground">Recibida: </dt>
                <dd className="inline">
                    {formatearFechaHora(solicitud.recibida_en)}
                </dd>
            </div>
            {solicitud.atendida_en && (
                <div>
                    <dt className="inline text-muted-foreground">
                        {solicitud.estado === 'descartada'
                            ? 'Descartada: '
                            : 'Atendida: '}
                    </dt>
                    <dd className="inline">
                        {formatearFechaHora(solicitud.atendida_en)}
                        {solicitud.atendida_por &&
                            ` · ${solicitud.atendida_por}`}
                    </dd>
                </div>
            )}
        </dl>
    );
}

function Tarjeta({ solicitud }: { solicitud: Solicitud }) {
    return (
        <article
            aria-labelledby={`demo-${solicitud.id}`}
            className="grid min-w-0 gap-4 rounded-xl border border-border bg-card p-4 md:p-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]"
        >
            <div className="grid content-start gap-3">
                <h2
                    id={`demo-${solicitud.id}`}
                    className="text-titulo-tarjeta font-semibold break-words"
                >
                    {solicitud.municipalidad_declarada}
                </h2>
                <Insignias solicitud={solicitud} />
                <Contacto solicitud={solicitud} />
                <Fechas solicitud={solicitud} />
            </div>

            <div className="grid content-start gap-3">
                <div>
                    <h3 className="text-ayuda font-semibold text-muted-foreground">
                        Mensaje
                    </h3>
                    <p className="text-cuerpo">
                        {solicitud.mensaje ? (
                            <TextoPlano texto={solicitud.mensaje} />
                        ) : (
                            <span className="text-muted-foreground">
                                Borrado al anonimizar.
                            </span>
                        )}
                    </p>
                </div>
                {solicitud.nota && (
                    <div>
                        <h3 className="text-ayuda font-semibold text-muted-foreground">
                            Nota de atención
                        </h3>
                        <p className="text-cuerpo">
                            <TextoPlano texto={solicitud.nota} />
                        </p>
                    </div>
                )}
                <Acciones solicitud={solicitud} />
            </div>
        </article>
    );
}

/**
 * Solicitudes de demo de la landing (FR-020 a FR-022a): filtro por estado, fechas en hora de
 * Lima, atención con nota, descarte como spam y anonimización manual con confirmación.
 */
export default function SolicitudesDeDemo({ estado, solicitudes }: Props) {
    setLayoutProps({
        breadcrumbs: [{ title: 'Solicitudes de demo', href: index() }],
    });

    return (
        <>
            <Head title="Solicitudes de demo" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Solicitudes de demo
                    </h1>
                    <p className="max-w-3xl text-cuerpo text-muted-foreground">
                        Pedidos de demostración enviados desde la landing, del
                        más reciente al más antiguo. Los datos de contacto se
                        anonimizan solos al cumplir el plazo de conservación.
                        Fechas en hora de Lima.
                    </p>
                </header>

                <FiltroDeEstado actual={estado} />

                {solicitudes.data.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="text-ayuda text-muted-foreground">
                            {VACIO[estado]}
                        </p>
                    </div>
                ) : (
                    <>
                        <ul className="flex flex-col gap-3">
                            {solicitudes.data.map((solicitud) => (
                                <li key={solicitud.id}>
                                    <Tarjeta solicitud={solicitud} />
                                </li>
                            ))}
                        </ul>

                        <Paginacion pagina={solicitudes} />
                    </>
                )}
            </div>
        </>
    );
}
