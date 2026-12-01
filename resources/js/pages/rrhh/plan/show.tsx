import { Form, Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConsumoDelPlan from '@/components/consumo-del-plan';
import type { MetricasDeUso } from '@/components/consumo-del-plan';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import InputError from '@/components/input-error';
import SelectorDePeriodo, {
    PERIODOS,
} from '@/components/landing/selector-de-periodo';
import TarjetaDePlan, {
    formatearAlmacenamiento,
} from '@/components/landing/tarjeta-de-plan';
import {
    CLASE_AREA_DE_TEXTO,
    CLASE_SELECT,
} from '@/components/municipalidad-formulario';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearFechaHora } from '@/lib/fecha';
import { formatearSoles } from '@/lib/moneda';
import { show } from '@/routes/rrhh/plan';
import { retirar, store } from '@/routes/rrhh/plan/solicitudes';
import type { PeriodoDePago, PlanPublico } from '@/types';

type PlanContratado = {
    id: number;
    nombre: string;
    periodo: PeriodoDePago;
    periodo_etiqueta: string;
    precio_pactado_centimos: number;
    max_usuarios: number;
    max_convocatorias_activas: number;
    max_almacenamiento_mb: number;
};

type Solicitud = {
    id: number;
    estado: 'pendiente' | 'aprobada' | 'rechazada';
    estado_etiqueta: string;
    plan_solicitado: string | null;
    periodo_solicitado: PeriodoDePago;
    periodo_solicitado_etiqueta: string;
    comentario: string;
    enviada_en: string;
    observacion: string | null;
    resuelta_en: string | null;
    precio_aplicado_centimos: number | null;
};

type Props = {
    plan_contratado: PlanContratado;
    uso: MetricasDeUso;
    planes: PlanPublico[];
    solicitud: Solicitud | null;
    puede_solicitar: boolean;
};

const MAXIMO_COMENTARIO = 1000;

/** Id del texto que explica por qué no se puede retirar ni solicitar. */
const MOTIVO_SOLO_LECTURA = 'motivo-solo-lectura-plan';

const POR_PERIODO: Record<PeriodoDePago, string> = {
    mensual: 'al mes',
    trimestral: 'por trimestre',
    anual: 'al año',
};

const VARIANTE_DEL_ESTADO = {
    pendiente: 'outline',
    aprobada: 'secondary',
    rechazada: 'destructive',
} as const;

function TextoPlano({ texto }: { texto: string }) {
    return <span className="break-words whitespace-pre-line">{texto}</span>;
}

function PlanContratadoActual({ plan }: { plan: PlanContratado }) {
    return (
        <section
            aria-labelledby="titulo-plan-contratado"
            className="grid gap-4 rounded-xl border border-border bg-card p-5 md:p-6"
        >
            <h2
                id="titulo-plan-contratado"
                className="text-titulo-tarjeta font-semibold"
            >
                Plan contratado
            </h2>
            <dl className="grid gap-3 text-celda sm:grid-cols-3">
                <div>
                    <dt className="text-muted-foreground">Plan</dt>
                    <dd className="text-cuerpo font-semibold">{plan.nombre}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Periodo</dt>
                    <dd className="text-cuerpo font-semibold">
                        {plan.periodo_etiqueta}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Precio pactado</dt>
                    <dd className="text-cuerpo font-semibold">
                        {formatearSoles(plan.precio_pactado_centimos)}{' '}
                        {POR_PERIODO[plan.periodo]}
                        <span className="block text-ayuda font-normal text-muted-foreground">
                            incluye IGV
                        </span>
                    </dd>
                </div>
            </dl>
            <p className="text-ayuda text-muted-foreground">
                Límites: hasta {plan.max_usuarios} usuarios de personal, hasta{' '}
                {plan.max_convocatorias_activas} convocatorias activas y{' '}
                {formatearAlmacenamiento(plan.max_almacenamiento_mb)} para
                expedientes.
            </p>
        </section>
    );
}

function SolicitudActual({
    solicitud,
    slug,
    motivoDeshabilitado,
}: {
    solicitud: Solicitud;
    slug: string;
    motivoDeshabilitado?: string;
}) {
    const plan = solicitud.plan_solicitado ?? 'un plan que ya no se ofrece';

    return (
        <section
            aria-labelledby="titulo-solicitud"
            className="grid gap-3 rounded-xl border border-border bg-card p-5 md:p-6"
        >
            <div className="flex flex-wrap items-center gap-2">
                <h2
                    id="titulo-solicitud"
                    className="text-titulo-tarjeta font-semibold"
                >
                    {solicitud.estado === 'pendiente'
                        ? 'Solicitud de cambio pendiente'
                        : 'Última solicitud de cambio'}
                </h2>
                <Badge
                    variant={VARIANTE_DEL_ESTADO[solicitud.estado]}
                    className="h-6 rounded-full px-2.5"
                >
                    {solicitud.estado_etiqueta}
                </Badge>
            </div>

            <dl className="grid gap-2 text-celda">
                <div>
                    <dt className="inline text-muted-foreground">
                        Plan solicitado:{' '}
                    </dt>
                    <dd className="inline">
                        {plan},{' '}
                        {solicitud.periodo_solicitado_etiqueta.toLowerCase()}
                    </dd>
                </div>
                <div>
                    <dt className="inline text-muted-foreground">Enviada: </dt>
                    <dd className="inline">
                        {formatearFechaHora(solicitud.enviada_en)} (hora de
                        Lima)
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
                {solicitud.precio_aplicado_centimos !== null && (
                    <div>
                        <dt className="inline text-muted-foreground">
                            Precio aplicado:{' '}
                        </dt>
                        <dd className="inline">
                            {formatearSoles(solicitud.precio_aplicado_centimos)}{' '}
                            {POR_PERIODO[solicitud.periodo_solicitado]} (incluye
                            IGV)
                        </dd>
                    </div>
                )}
                <div>
                    <dt className="text-muted-foreground">Comentario</dt>
                    <dd className="text-cuerpo">
                        <TextoPlano texto={solicitud.comentario} />
                    </dd>
                </div>
                {solicitud.observacion && (
                    <div>
                        <dt className="text-muted-foreground">
                            Observación del Súper Admin
                        </dt>
                        <dd className="text-cuerpo">
                            <TextoPlano texto={solicitud.observacion} />
                        </dd>
                    </div>
                )}
            </dl>

            {solicitud.estado === 'pendiente' && (
                <div>
                    <DialogoDeAccion
                        disparador="Retirar solicitud"
                        titulo="¿Retirar la solicitud de cambio de plan?"
                        descripcion="La solicitud queda como retirada y el plan contratado no cambia. Después se puede enviar una nueva."
                        accion={retirar.form([slug, solicitud.id])}
                        etiquetaConfirmar="Retirar solicitud"
                        motivoDeshabilitado={motivoDeshabilitado}
                        peligro
                    />
                </div>
            )}
        </section>
    );
}

function FormularioDeSolicitud({
    slug,
    planes,
    contratado,
}: {
    slug: string;
    planes: PlanPublico[];
    contratado: PlanContratado;
}) {
    const [comentario, setComentario] = useState('');

    return (
        <section
            aria-labelledby="titulo-formulario"
            className="grid gap-4 rounded-xl border border-border bg-card p-5 md:p-6"
        >
            <div className="grid gap-1">
                <h2
                    id="titulo-formulario"
                    className="text-titulo-tarjeta font-semibold"
                >
                    Solicitar un cambio de plan
                </h2>
                <p className="text-ayuda text-muted-foreground">
                    La solicitud la aprueba o la rechaza el Súper Admin. Si se
                    aprueba, el nuevo plan rige de inmediato con el precio
                    vigente del periodo elegido; llega un correo con el
                    resultado.
                </p>
            </div>

            <Form
                {...store.form(slug)}
                options={{ preserveScroll: true }}
                resetOnSuccess
                onSuccess={() => setComentario('')}
                className="grid gap-4"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="plan_id">Plan</Label>
                                <select
                                    id="plan_id"
                                    name="plan_id"
                                    required
                                    defaultValue=""
                                    className={CLASE_SELECT}
                                    aria-invalid={
                                        errors.plan_id ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.plan_id
                                            ? 'plan_id-error'
                                            : undefined
                                    }
                                >
                                    <option value="" disabled>
                                        Elegir un plan
                                    </option>
                                    {planes.map((plan) => (
                                        <option key={plan.id} value={plan.id}>
                                            {plan.nombre}
                                            {plan.id === contratado.id
                                                ? ' (actual)'
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="plan_id-error"
                                    role="alert"
                                    message={errors.plan_id}
                                    className="text-destructive"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="periodo">Periodo</Label>
                                <select
                                    id="periodo"
                                    name="periodo"
                                    required
                                    defaultValue={contratado.periodo}
                                    className={CLASE_SELECT}
                                    aria-invalid={
                                        errors.periodo ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.periodo
                                            ? 'periodo-error'
                                            : undefined
                                    }
                                >
                                    {PERIODOS.map((opcion) => (
                                        <option
                                            key={opcion.valor}
                                            value={opcion.valor}
                                        >
                                            {opcion.etiqueta}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="periodo-error"
                                    role="alert"
                                    message={errors.periodo}
                                    className="text-destructive"
                                />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="comentario">Comentario</Label>
                            <textarea
                                id="comentario"
                                name="comentario"
                                rows={4}
                                required
                                maxLength={MAXIMO_COMENTARIO}
                                value={comentario}
                                onChange={(evento) =>
                                    setComentario(evento.target.value)
                                }
                                className={CLASE_AREA_DE_TEXTO}
                                aria-invalid={
                                    errors.comentario ? true : undefined
                                }
                                aria-describedby={
                                    errors.comentario
                                        ? 'comentario-error comentario-contador'
                                        : 'comentario-contador'
                                }
                            />
                            <p
                                id="comentario-contador"
                                className="text-ayuda text-muted-foreground"
                            >
                                {comentario.length} de {MAXIMO_COMENTARIO}{' '}
                                caracteres. Motivo del cambio, para el Súper
                                Admin.
                            </p>
                            <InputError
                                id="comentario-error"
                                role="alert"
                                message={errors.comentario}
                                className="text-destructive"
                            />
                        </div>

                        <div>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                Enviar solicitud
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </section>
    );
}

/**
 * «Mi plan» del RRHH (FR-023 a FR-025, FR-038): plan contratado con periodo y precio pactado,
 * uso frente a cada límite con la cifra en texto, planes visibles con las tarjetas de la
 * landing, la solicitud pendiente (retirable) o la última resuelta, y el formulario para pedir
 * un cambio. En solo lectura (municipalidad suspendida) no hay formulario ni retiro.
 */
export default function MiPlan({
    plan_contratado,
    uso,
    planes,
    solicitud,
    puede_solicitar,
}: Props) {
    const { municipalidadSlug, municipalidadEstado } = usePage().props;
    const slug = municipalidadSlug ?? '';
    const [periodo, setPeriodo] = useState<PeriodoDePago>(
        plan_contratado.periodo,
    );
    const soloLectura = municipalidadEstado !== 'activa';

    setLayoutProps({
        breadcrumbs: [{ title: 'Mi plan', href: show(slug) }],
    });

    return (
        <>
            <Head title="Mi plan" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">Mi plan</h1>
                    <p className="max-w-3xl text-cuerpo text-muted-foreground">
                        Plan contratado por la municipalidad, su uso actual y
                        los planes disponibles para solicitar un cambio. Todos
                        los precios incluyen IGV.
                    </p>
                </header>

                {soloLectura && (
                    <p
                        id={MOTIVO_SOLO_LECTURA}
                        role="status"
                        className="rounded-lg bg-warning-soft px-3 py-2 text-ayuda text-warning"
                    >
                        La municipalidad no está activa: solo se permite
                        consultar. No se pueden enviar ni retirar solicitudes de
                        cambio de plan.
                    </p>
                )}

                <PlanContratadoActual plan={plan_contratado} />

                <section
                    aria-labelledby="titulo-uso"
                    className="grid gap-4 rounded-xl border border-border bg-card p-5 md:p-6"
                >
                    <h2
                        id="titulo-uso"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Uso del plan
                    </h2>
                    <ConsumoDelPlan metricas={uso} />
                    <p className="text-ayuda text-muted-foreground">
                        El almacenamiento cuenta los PDF guardados: las bases y
                        los formatos verificados, los sustentos verificados de
                        las postulaciones (también los de borradores y de
                        versiones reemplazadas hasta su limpieza diaria) y las
                        constancias. Superar el límite no impide recibir
                        postulaciones.
                    </p>
                </section>

                {solicitud && (
                    <SolicitudActual
                        solicitud={solicitud}
                        slug={slug}
                        motivoDeshabilitado={
                            soloLectura ? MOTIVO_SOLO_LECTURA : undefined
                        }
                    />
                )}

                {puede_solicitar && planes.length > 0 && (
                    <FormularioDeSolicitud
                        slug={slug}
                        planes={planes}
                        contratado={plan_contratado}
                    />
                )}

                {planes.length > 0 && (
                    <section
                        aria-labelledby="titulo-planes"
                        className="grid gap-4"
                    >
                        <h2
                            id="titulo-planes"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            Planes disponibles
                        </h2>
                        <SelectorDePeriodo
                            periodo={periodo}
                            onCambiar={setPeriodo}
                        />
                        <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {planes.map((plan) => (
                                <li key={plan.id} className="flex">
                                    <TarjetaDePlan
                                        plan={plan}
                                        periodo={periodo}
                                        conDemo={false}
                                        tratoNeutro
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}
