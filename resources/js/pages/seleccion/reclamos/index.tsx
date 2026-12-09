import { Head, Link, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import {
    CLASE_AREA_DE_TEXTO,
    CLASE_SELECT,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearFechaHora } from '@/lib/fecha';
import { index as seleccion } from '@/routes/seleccion';
import { show as evaluarCurricular } from '@/routes/seleccion/curricular';
import { index as entrevista } from '@/routes/seleccion/entrevista';
import { index as panel } from '@/routes/seleccion/evaluacion';
import { index, update } from '@/routes/seleccion/reclamos';
import type {
    PropsDeLosReclamos as Props,
    ReclamoDeLaBandeja,
} from '@/types/evaluacion';

type Argumentos = { municipalidad: string; convocatoria: number };

export const LIMITE_DE_LA_RESPUESTA = 3000;

/**
 * Formulario para resolver un reclamo: estado «fundado» o «infundado» y respuesta obligatoria.
 * Solo lo ve el comité vigente; el servidor vuelve a comprobarlo.
 */
function Resolver({
    reclamo,
    argumentos,
}: {
    reclamo: ReclamoDeLaBandeja;
    argumentos: Argumentos;
}) {
    const id = useId();
    const { data, setData, put, processing, errors } = useForm({
        estado: 'infundado',
        respuesta: '',
    });
    const errores: Record<string, string | undefined> = errors;

    function resolver(evento: FormEvent) {
        evento.preventDefault();
        put(update({ ...argumentos, reclamo: reclamo.id }).url, {
            preserveScroll: true,
        });
    }

    return (
        <form onSubmit={resolver} noValidate className="grid gap-3">
            <div className="grid gap-1">
                <Label htmlFor={`${id}-estado`}>Decisión</Label>
                <select
                    id={`${id}-estado`}
                    value={data.estado}
                    onChange={(e) => setData('estado', e.target.value)}
                    className={CLASE_SELECT}
                >
                    <option value="fundado">
                        Fundado (se corrige la evaluación)
                    </option>
                    <option value="infundado">Infundado</option>
                </select>
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`${id}-respuesta`}>
                    Respuesta al postulante (obligatoria)
                </Label>
                <textarea
                    id={`${id}-respuesta`}
                    value={data.respuesta}
                    onChange={(e) => setData('respuesta', e.target.value)}
                    maxLength={LIMITE_DE_LA_RESPUESTA}
                    rows={4}
                    required
                    aria-required="true"
                    aria-invalid={errores.respuesta ? true : undefined}
                    aria-describedby={`${id}-error`}
                    className={CLASE_AREA_DE_TEXTO}
                />
                <div id={`${id}-error`} role="alert">
                    <InputError
                        message={
                            errores.respuesta ?? errores.estado ?? errores.plazo
                        }
                    />
                </div>
            </div>
            <Button type="submit" disabled={processing} className="w-fit">
                {processing && <Spinner />}
                Resolver reclamo
            </Button>
        </form>
    );
}

/**
 * Reclamos de la convocatoria (FR-031, FR-033), por etapa y publicación. El texto del reclamo es
 * texto plano: React lo escapa y se respetan los saltos de línea sin interpretarlo como HTML.
 */
export default function Reclamos({
    convocatoria,
    etapas,
    pendientes,
    puede_resolver: puedeResolver,
}: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: convocatoria.codigo, href: panel(argumentos) },
            { title: 'Reclamos', href: index(argumentos) },
        ],
    });

    return (
        <>
            <Head title={`Reclamos · ${convocatoria.codigo}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="grid justify-items-start gap-2">
                    <h1 className="text-titulo-pagina font-bold">Reclamos</h1>
                    <p className="font-mono font-semibold break-words">
                        {convocatoria.codigo}
                    </p>
                    <p className="text-ayuda text-muted-foreground">
                        {pendientes === 0
                            ? 'No hay reclamos por resolver.'
                            : pendientes === 1
                              ? '1 reclamo por resolver.'
                              : `${pendientes} reclamos por resolver.`}
                    </p>
                </header>

                {!puedeResolver && (
                    <Alert role="note">
                        <AlertDescription>
                            Solo los miembros vigentes del comité resuelven los
                            reclamos; el resto solo puede consultarlos.
                        </AlertDescription>
                    </Alert>
                )}

                {etapas.length === 0 && (
                    <p className="rounded-xl border border-border bg-card p-5 text-muted-foreground">
                        Todavía no se publicó ninguna etapa, así que no hay
                        reclamos.
                    </p>
                )}

                {etapas.map((etapa) => (
                    <section
                        key={etapa.etapa}
                        aria-labelledby={`etapa-${etapa.etapa}`}
                        className="grid gap-4"
                    >
                        <h2
                            id={`etapa-${etapa.etapa}`}
                            className="text-titulo-tarjeta font-semibold"
                        >
                            {etapa.etiqueta}
                        </h2>

                        {etapa.publicaciones.map((publicacion) => (
                            <div key={publicacion.id} className="grid gap-3">
                                <h3 className="text-etiqueta font-semibold">
                                    Publicación {publicacion.numero} ·{' '}
                                    {formatearFechaHora(
                                        publicacion.publicada_en,
                                    )}
                                </h3>

                                {publicacion.reclamos.length === 0 && (
                                    <p className="text-muted-foreground">
                                        Sin reclamos.
                                    </p>
                                )}

                                {publicacion.reclamos.map((reclamo) => (
                                    <article
                                        key={reclamo.id}
                                        aria-label={reclamo.numero}
                                        className="grid gap-3 rounded-xl border border-border bg-card p-4"
                                    >
                                        <div className="grid gap-1">
                                            <h4 className="font-semibold">
                                                {reclamo.numero} ·{' '}
                                                {reclamo.estado_etiqueta}
                                            </h4>
                                            <p className="break-words">
                                                {reclamo.nombres}
                                                <span className="block font-mono text-ayuda text-muted-foreground">
                                                    {reclamo.codigo}
                                                </span>
                                            </p>
                                            <p className="text-ayuda text-muted-foreground">
                                                Presentado el{' '}
                                                {formatearFechaHora(
                                                    reclamo.presentado_en,
                                                )}
                                                .
                                            </p>
                                        </div>

                                        <p className="text-cuerpo break-words whitespace-pre-line">
                                            {reclamo.texto ??
                                                'El texto se eliminó por el plazo de retención.'}
                                        </p>

                                        {reclamo.respuesta && (
                                            <p className="text-cuerpo break-words whitespace-pre-line">
                                                Respuesta: {reclamo.respuesta}
                                            </p>
                                        )}

                                        {etapa.etapa === 'curricular' && (
                                            <Link
                                                href={evaluarCurricular({
                                                    ...argumentos,
                                                    postulacion:
                                                        reclamo.postulacion_id,
                                                })}
                                                className="w-fit rounded-sm text-etiqueta font-semibold underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                            >
                                                Ver la evaluación de{' '}
                                                {reclamo.codigo}
                                            </Link>
                                        )}

                                        {reclamo.estado === 'fundado' &&
                                            puedeResolver && (
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    className="w-fit"
                                                >
                                                    <Link
                                                        href={
                                                            etapa.etapa ===
                                                            'curricular'
                                                                ? evaluarCurricular(
                                                                      {
                                                                          ...argumentos,
                                                                          postulacion:
                                                                              reclamo.postulacion_id,
                                                                      },
                                                                  )
                                                                : etapa.etapa ===
                                                                    'entrevista'
                                                                  ? entrevista(
                                                                        argumentos,
                                                                    )
                                                                  : entrevista(
                                                                        argumentos,
                                                                    )
                                                        }
                                                    >
                                                        Corregir evaluación
                                                    </Link>
                                                </Button>
                                            )}

                                        {reclamo.estado === 'presentado' &&
                                            puedeResolver && (
                                                <Resolver
                                                    reclamo={reclamo}
                                                    argumentos={argumentos}
                                                />
                                            )}
                                    </article>
                                ))}
                            </div>
                        ))}
                    </section>
                ))}
            </div>
        </>
    );
}
