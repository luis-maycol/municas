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
import { formatearSoles } from '@/lib/moneda';
import { cn } from '@/lib/utils';
import { index, update } from '@/routes/admin/cambios-plan';

type Estado = 'pendiente' | 'aprobada' | 'rechazada' | 'retirada';
type Limite = 'usuarios' | 'convocatorias_activas' | 'almacenamiento';

type Solicitud = {
    id: number;
    municipalidad: string;
    plan_actual: string;
    periodo_actual_etiqueta: string;
    precio_actual_centimos: number;
    plan_solicitado: string;
    periodo_solicitado_etiqueta: string;
    comentario: string;
    enviada_en: string;
    estado: Estado;
    estado_etiqueta: string;
    observacion: string | null;
    resuelta_en: string | null;
    retirada_en: string | null;
    precio_aplicado_centimos: number | null;
    precio_a_aplicar_centimos: number | null;
    limites_superados: Limite[];
    municipalidad_activa: boolean;
};

type Props = {
    estado: Estado;
    solicitudes: Paginado<Solicitud>;
};

const FILTROS: { valor: Estado; etiqueta: string }[] = [
    { valor: 'pendiente', etiqueta: 'Pendientes' },
    { valor: 'aprobada', etiqueta: 'Aprobadas' },
    { valor: 'rechazada', etiqueta: 'Rechazadas' },
    { valor: 'retirada', etiqueta: 'Retiradas' },
];

const VACIO: Record<Estado, string> = {
    pendiente: 'No hay solicitudes de cambio de plan pendientes.',
    aprobada: 'No hay solicitudes de cambio de plan aprobadas.',
    rechazada: 'No hay solicitudes de cambio de plan rechazadas.',
    retirada: 'No hay solicitudes de cambio de plan retiradas.',
};

const VARIANTE_DEL_ESTADO = {
    pendiente: 'outline',
    aprobada: 'secondary',
    rechazada: 'destructive',
    retirada: 'outline',
} as const;

const NOMBRE_DEL_LIMITE: Record<Limite, string> = {
    usuarios: 'usuarios',
    convocatorias_activas: 'convocatorias activas',
    almacenamiento: 'almacenamiento',
};

function FiltroDeEstado({ actual }: { actual: Estado }) {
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

/**
 * Texto libre del RRHH o del Súper Admin: texto plano (React escapa el HTML) con sus saltos
 * de línea.
 */
function TextoPlano({ texto }: { texto: string }) {
    return <span className="break-words whitespace-pre-line">{texto}</span>;
}

function AvisoDeLimites({ limites }: { limites: Limite[] }) {
    if (limites.length === 0) {
        return (
            <p className="text-ayuda text-muted-foreground">
                El uso actual cabe en los límites del plan solicitado.
            </p>
        );
    }

    return (
        <p className="rounded-lg bg-warning-soft px-3 py-2 text-ayuda text-warning">
            El uso actual ya supera el límite de{' '}
            {limites.map((limite) => NOMBRE_DEL_LIMITE[limite]).join(', ')} del
            plan solicitado. No se cierra ni se elimina nada: solo se impiden
            nuevas altas hasta quedar bajo el límite.
        </p>
    );
}

function Acciones({ solicitud }: { solicitud: Solicitud }) {
    const motivoInactiva = `inactiva-${solicitud.id}`;

    return (
        <div className="grid gap-2">
            {!solicitud.municipalidad_activa && (
                <p
                    id={motivoInactiva}
                    className="rounded-lg bg-warning-soft px-3 py-2 text-ayuda text-warning"
                >
                    La municipalidad no está activa: la solicitud solo puede
                    rechazarse.
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <DialogoDeAccion
                    disparador="Aprobar"
                    titulo={`¿Aprobar el cambio de plan de ${solicitud.municipalidad}?`}
                    descripcion={
                        <>
                            La municipalidad pasa en este momento a{' '}
                            <strong>
                                {solicitud.plan_solicitado} (
                                {solicitud.periodo_solicitado_etiqueta.toLowerCase()}
                                )
                            </strong>{' '}
                            con el precio vigente:{' '}
                            <strong>
                                {formatearSoles(
                                    solicitud.precio_a_aplicar_centimos ?? 0,
                                )}
                            </strong>{' '}
                            (incluye IGV). Cada RRHH activo recibe un correo.
                        </>
                    }
                    accion={update.form(solicitud.id)}
                    etiquetaConfirmar="Aprobar cambio"
                    varianteDisparador="default"
                    motivoDeshabilitado={
                        solicitud.municipalidad_activa
                            ? undefined
                            : motivoInactiva
                    }
                >
                    <input type="hidden" name="decision" value="aprobar" />
                    <input
                        type="hidden"
                        name="precio_esperado_centimos"
                        value={solicitud.precio_a_aplicar_centimos ?? ''}
                    />
                    <AvisoDeLimites limites={solicitud.limites_superados} />
                </DialogoDeAccion>

                <DialogoDeAccion
                    disparador="Rechazar"
                    titulo={`¿Rechazar el cambio de plan de ${solicitud.municipalidad}?`}
                    descripcion="La municipalidad conserva su plan. Cada RRHH activo recibe un correo con la observación."
                    accion={update.form(solicitud.id)}
                    etiquetaConfirmar="Rechazar solicitud"
                    camposConError={['observacion']}
                    peligro
                >
                    {(errores) => (
                        <>
                            <input
                                type="hidden"
                                name="decision"
                                value="rechazar"
                            />
                            <Campo
                                id={`observacion-${solicitud.id}`}
                                etiqueta="Observación"
                                ayuda="Obligatoria, hasta 1000 caracteres. Se envía al RRHH en el correo."
                                error={errores.observacion}
                            >
                                {(describedBy) => (
                                    <textarea
                                        id={`observacion-${solicitud.id}`}
                                        name="observacion"
                                        required
                                        maxLength={1000}
                                        rows={4}
                                        className={CLASE_AREA_DE_TEXTO}
                                        aria-invalid={
                                            errores.observacion
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>
                        </>
                    )}
                </DialogoDeAccion>
            </div>
        </div>
    );
}

function Tarjeta({ solicitud }: { solicitud: Solicitud }) {
    return (
        <article
            aria-labelledby={`cambio-${solicitud.id}`}
            className="grid min-w-0 gap-4 rounded-xl border border-border bg-card p-4 md:p-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]"
        >
            <div className="grid content-start gap-3">
                <h2
                    id={`cambio-${solicitud.id}`}
                    className="text-titulo-tarjeta font-semibold break-words"
                >
                    {solicitud.municipalidad}
                </h2>
                <span className="flex flex-wrap gap-1.5">
                    <Badge
                        variant={VARIANTE_DEL_ESTADO[solicitud.estado]}
                        className="h-6 rounded-full px-2.5"
                    >
                        {solicitud.estado_etiqueta}
                    </Badge>
                    {!solicitud.municipalidad_activa && (
                        <Badge
                            variant="outline"
                            className="h-6 rounded-full px-2.5"
                        >
                            Municipalidad no activa
                        </Badge>
                    )}
                </span>
                <dl className="grid gap-1 text-celda">
                    <div>
                        <dt className="inline text-muted-foreground">
                            Enviada:{' '}
                        </dt>
                        <dd className="inline">
                            {formatearFechaHora(solicitud.enviada_en)}
                        </dd>
                    </div>
                    {solicitud.resuelta_en && (
                        <div>
                            <dt className="inline text-muted-foreground">
                                Resuelta:{' '}
                            </dt>
                            <dd className="inline">
                                {formatearFechaHora(solicitud.resuelta_en)}
                            </dd>
                        </div>
                    )}
                    {solicitud.retirada_en && (
                        <div>
                            <dt className="inline text-muted-foreground">
                                Retirada:{' '}
                            </dt>
                            <dd className="inline">
                                {formatearFechaHora(solicitud.retirada_en)}
                            </dd>
                        </div>
                    )}
                </dl>
            </div>

            <div className="grid content-start gap-3">
                <dl className="grid gap-2 text-celda sm:grid-cols-2">
                    <div>
                        <dt className="text-muted-foreground">Plan actual</dt>
                        <dd>
                            {solicitud.plan_actual},{' '}
                            {solicitud.periodo_actual_etiqueta.toLowerCase()} ·{' '}
                            {formatearSoles(solicitud.precio_actual_centimos)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">
                            Plan solicitado
                        </dt>
                        <dd>
                            {solicitud.plan_solicitado},{' '}
                            {solicitud.periodo_solicitado_etiqueta.toLowerCase()}
                            {solicitud.precio_a_aplicar_centimos !== null &&
                                ` · ${formatearSoles(solicitud.precio_a_aplicar_centimos)} a aplicar`}
                            {solicitud.precio_aplicado_centimos !== null &&
                                ` · ${formatearSoles(solicitud.precio_aplicado_centimos)} aplicado`}
                        </dd>
                    </div>
                </dl>
                <p className="text-ayuda text-muted-foreground">
                    Montos con IGV incluido.
                </p>
                <div>
                    <h3 className="text-ayuda font-semibold text-muted-foreground">
                        Comentario del RRHH
                    </h3>
                    <p className="text-cuerpo">
                        <TextoPlano texto={solicitud.comentario} />
                    </p>
                </div>
                {solicitud.observacion && (
                    <div>
                        <h3 className="text-ayuda font-semibold text-muted-foreground">
                            Observación
                        </h3>
                        <p className="text-cuerpo">
                            <TextoPlano texto={solicitud.observacion} />
                        </p>
                    </div>
                )}
                {solicitud.estado === 'pendiente' && (
                    <>
                        <AvisoDeLimites limites={solicitud.limites_superados} />
                        <Acciones solicitud={solicitud} />
                    </>
                )}
            </div>
        </article>
    );
}

/**
 * Solicitudes de cambio de plan (FR-027, FR-028): filtro por estado, fechas en hora de Lima,
 * aprobación que muestra antes de confirmar el precio a aplicar y los límites que quedarían
 * superados (y envía ese precio como `precio_esperado_centimos`), y rechazo con observación
 * obligatoria. Si la municipalidad no está activa, solo se puede rechazar.
 */
export default function CambiosDePlan({ estado, solicitudes }: Props) {
    setLayoutProps({
        breadcrumbs: [{ title: 'Cambios de plan', href: index() }],
    });

    return (
        <>
            <Head title="Cambios de plan" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Cambios de plan
                    </h1>
                    <p className="max-w-3xl text-cuerpo text-muted-foreground">
                        Solicitudes de cambio de plan enviadas por el RRHH de
                        cada municipalidad, de la más reciente a la más antigua.
                        Al aprobar, el nuevo plan rige de inmediato con el
                        precio vigente. Fechas en hora de Lima.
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
