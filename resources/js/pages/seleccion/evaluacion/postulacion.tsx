import { Head, Link, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useId } from 'react';
import AvisoDeVersionCambiada from '@/components/evaluacion/aviso-de-version-cambiada';
import TarjetaDeRequisito from '@/components/evaluacion/tarjeta-de-requisito';
import { CLASE_AREA_DE_TEXTO } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatearFechaHoraConSegundos } from '@/lib/fecha';
import { index as seleccion } from '@/routes/seleccion';
import { index, show, update } from '@/routes/seleccion/curricular';
import { show as verSustento } from '@/routes/seleccion/sustentos';
import type {
    PropsDeLaEvaluacionDeUnaPostulacion as Props,
    ValorDeMarca,
} from '@/types/evaluacion';
import type { Bonificacion } from '@/types/seleccion';

type DecisionDeBonificacion = {
    aceptada: boolean | null;
    observacion: string;
};

type Datos = {
    version: number | null;
    marcas: Record<string, ValorDeMarca>;
    bonificaciones: Partial<Record<Bonificacion, DecisionDeBonificacion>>;
};

const ETIQUETAS = {
    sin_evaluar: 'Sin evaluar',
    en_curso: 'En curso',
    apta: 'Apta',
    no_apta: 'No apta',
} as const;

const CLASE_OPCION =
    'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-input px-3 py-2 has-[:checked]:border-primary has-[:checked]:bg-accent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring';

function datosIniciales({
    expediente,
    evaluacion,
    bonificaciones_activas,
}: Props): Datos {
    const marcas: Datos['marcas'] = {};

    for (const requisito of expediente.requisitos) {
        const guardada = evaluacion?.marcas[String(requisito.id)];
        marcas[String(requisito.id)] = {
            cumple: guardada?.cumple ?? null,
            observacion: guardada?.observacion ?? '',
        };
    }

    const bonificaciones: Datos['bonificaciones'] = {};

    for (const declarada of expediente.bonificaciones) {
        if (bonificaciones_activas.includes(declarada.tipo)) {
            const guardada = evaluacion?.bonificaciones[declarada.tipo];
            bonificaciones[declarada.tipo] = {
                aceptada: guardada?.aceptada ?? null,
                observacion: guardada?.observacion ?? '',
            };
        }
    }

    return { version: evaluacion?.version ?? null, marcas, bonificaciones };
}

function DecisionDeLaBonificacion({
    etiqueta,
    valor,
    error,
    alCambiar,
    deshabilitado,
}: {
    etiqueta: string;
    valor: DecisionDeBonificacion;
    error?: string;
    alCambiar: (valor: DecisionDeBonificacion) => void;
    deshabilitado: boolean;
}) {
    const id = useId();

    return (
        <li className="grid gap-3 rounded-xl border border-border bg-card p-5">
            <fieldset className="grid gap-2" disabled={deshabilitado}>
                <legend className="mb-1 font-semibold">
                    {etiqueta}: ¿se acepta la bonificación?
                </legend>
                <div className="grid gap-2 sm:grid-cols-2">
                    {[
                        { etiqueta: 'Se acepta', aceptada: true },
                        { etiqueta: 'No se acepta', aceptada: false },
                    ].map((opcion) => (
                        <label key={opcion.etiqueta} className={CLASE_OPCION}>
                            <input
                                type="radio"
                                name={`bonificacion-${id}`}
                                checked={valor.aceptada === opcion.aceptada}
                                onChange={() =>
                                    alCambiar({
                                        ...valor,
                                        aceptada: opcion.aceptada,
                                    })
                                }
                                className="size-4 accent-primary"
                            />
                            {opcion.etiqueta}
                        </label>
                    ))}
                </div>
            </fieldset>
            {valor.aceptada === false && (
                <div className="grid gap-2">
                    <Label htmlFor={`${id}-observacion`}>
                        Observación (obligatoria)
                    </Label>
                    <textarea
                        id={`${id}-observacion`}
                        value={valor.observacion}
                        onChange={(evento) =>
                            alCambiar({
                                ...valor,
                                observacion: evento.target.value,
                            })
                        }
                        maxLength={1000}
                        rows={3}
                        required
                        aria-required="true"
                        aria-invalid={error ? true : undefined}
                        aria-describedby={`${id}-error`}
                        disabled={deshabilitado}
                        className={CLASE_AREA_DE_TEXTO}
                    />
                </div>
            )}
            <div id={`${id}-error`} aria-live="polite">
                {error && (
                    <p className="text-ayuda text-destructive">{error}</p>
                )}
            </div>
        </li>
    );
}

function Formulario(props: Props) {
    const {
        convocatoria,
        postulacion,
        expediente,
        evaluacion,
        anterior,
        siguiente,
        puede_evaluar,
        reclamo_fundado: reclamoFundado,
    } = props;
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };
    const { data, setData, errors, processing, transform, submit } =
        useForm<Datos>(datosIniciales(props));
    const errores: Record<string, string | undefined> = errors;
    const marcadas = expediente.requisitos.filter(
        (requisito) => data.marcas[String(requisito.id)].cumple !== null,
    );
    const decididas = Object.entries(data.bonificaciones).filter(
        ([, decision]) => decision.aceptada !== null,
    ) as [Bonificacion, DecisionDeBonificacion][];

    const nadaQueEvaluar =
        expediente.requisitos.length === 0 &&
        Object.keys(data.bonificaciones).length === 0;

    transform((datos) => ({
        ...(reclamoFundado ? { reclamo_id: reclamoFundado.id } : {}),
        version: datos.version,
        marcas: marcadas.map((requisito) => ({
            requisito_id: requisito.id,
            cumple: datos.marcas[String(requisito.id)].cumple,
            observacion:
                datos.marcas[String(requisito.id)].cumple === false
                    ? datos.marcas[String(requisito.id)].observacion
                    : null,
        })),
        bonificaciones: decididas.map(([tipo, decision]) => ({
            tipo,
            aceptada: decision.aceptada,
            observacion: decision.aceptada ? null : decision.observacion,
        })),
    }));

    function guardar(evento: FormEvent) {
        evento.preventDefault();
        submit(update({ ...argumentos, postulacion: postulacion.id }), {
            preserveScroll: true,
        });
    }

    function errorDelRequisito(id: number): string | undefined {
        const posicion = marcadas.findIndex((requisito) => requisito.id === id);

        return posicion < 0
            ? undefined
            : (errores[`marcas.${posicion}.observacion`] ??
                  errores[`marcas.${posicion}.requisito_id`]);
    }

    const urlDelSustento = (sustento: number) =>
        verSustento.url({
            ...argumentos,
            postulacion: postulacion.id,
            sustento,
        });

    return (
        <form
            onSubmit={guardar}
            className="flex max-w-[880px] flex-col gap-6 p-4 md:p-8"
            noValidate
        >
            <header className="space-y-1">
                <h1 className="text-titulo-pagina font-bold break-words">
                    Evaluación de{' '}
                    <span className="font-mono">{postulacion.codigo}</span>
                </h1>
                <p className="text-ayuda text-muted-foreground">
                    {convocatoria.codigo} · {expediente.puesto} ·{' '}
                    {expediente.identidad.nombres} · versión {expediente.numero}{' '}
                    enviada el{' '}
                    {formatearFechaHoraConSegundos(expediente.enviada_en)} (hora
                    de Lima)
                </p>
                {evaluacion && (
                    <p className="text-ayuda font-semibold">
                        Estado: {ETIQUETAS[evaluacion.estado_curricular]}
                    </p>
                )}
            </header>

            <AvisoDeVersionCambiada titulo="La evaluación cambió mientras estaba abierta" />

            {errores.plazo && (
                <Alert variant="warning" role="alert">
                    <AlertTitle>Fuera de plazo</AlertTitle>
                    <AlertDescription>{errores.plazo}</AlertDescription>
                </Alert>
            )}

            {reclamoFundado && puede_evaluar && (
                <Alert role="note">
                    <AlertTitle>{reclamoFundado.numero} fundado</AlertTitle>
                    <AlertDescription>
                        Se puede corregir esta evaluación aunque su plazo ya
                        terminó. El cambio se publica cuando RRHH publique de
                        nuevo la etapa.
                    </AlertDescription>
                </Alert>
            )}

            {errores.reclamo_id && (
                <Alert variant="warning" role="alert">
                    <AlertTitle>El reclamo no habilita este cambio</AlertTitle>
                    <AlertDescription>{errores.reclamo_id}</AlertDescription>
                </Alert>
            )}

            {!puede_evaluar && (
                <Alert variant="warning" role="note">
                    <AlertTitle>Solo lectura</AlertTitle>
                    <AlertDescription>
                        No se pueden registrar marcas ahora: la evaluación está
                        fuera de su plazo o la cuenta no es de un miembro
                        vigente del comité.
                    </AlertDescription>
                </Alert>
            )}

            <section aria-labelledby="titulo-requisitos" className="grid gap-4">
                <h2
                    id="titulo-requisitos"
                    className="text-titulo-tarjeta font-semibold"
                >
                    Requisitos del puesto
                </h2>
                {nadaQueEvaluar && (
                    <p className="text-ayuda text-muted-foreground">
                        No hay requisitos ni bonificaciones que evaluar en esta
                        postulación.
                    </p>
                )}
                <ul className="grid gap-4">
                    {expediente.requisitos.map((requisito) => (
                        <TarjetaDeRequisito
                            key={requisito.id}
                            requisito={requisito}
                            valor={data.marcas[String(requisito.id)]}
                            error={errorDelRequisito(requisito.id)}
                            alCambiar={(valor) =>
                                setData('marcas', {
                                    ...data.marcas,
                                    [String(requisito.id)]: valor,
                                })
                            }
                            url={urlDelSustento}
                            deshabilitado={!puede_evaluar}
                        />
                    ))}
                </ul>
            </section>

            {Object.keys(data.bonificaciones).length > 0 && (
                <section
                    aria-labelledby="titulo-bonificaciones"
                    className="grid gap-4"
                >
                    <h2
                        id="titulo-bonificaciones"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Bonificaciones declaradas
                    </h2>
                    <ul className="grid gap-4">
                        {expediente.bonificaciones
                            .filter(
                                (declarada) =>
                                    declarada.tipo in data.bonificaciones,
                            )
                            .map((declarada) => {
                                const posicion = decididas.findIndex(
                                    ([tipo]) => tipo === declarada.tipo,
                                );

                                return (
                                    <DecisionDeLaBonificacion
                                        key={declarada.tipo}
                                        etiqueta={declarada.etiqueta}
                                        valor={
                                            data.bonificaciones[
                                                declarada.tipo as Bonificacion
                                            ] as DecisionDeBonificacion
                                        }
                                        error={
                                            posicion < 0
                                                ? undefined
                                                : (errores[
                                                      `bonificaciones.${posicion}.observacion`
                                                  ] ??
                                                  errores[
                                                      `bonificaciones.${posicion}.tipo`
                                                  ])
                                        }
                                        alCambiar={(valor) =>
                                            setData('bonificaciones', {
                                                ...data.bonificaciones,
                                                [declarada.tipo]: valor,
                                            })
                                        }
                                        deshabilitado={!puede_evaluar}
                                    />
                                );
                            })}
                    </ul>
                </section>
            )}

            <div className="flex flex-wrap items-center gap-3">
                {puede_evaluar && (
                    <Button
                        type="submit"
                        className="h-11"
                        disabled={processing || nadaQueEvaluar}
                    >
                        {processing ? 'Guardando…' : 'Guardar'}
                    </Button>
                )}
                <nav
                    aria-label="Otras postulaciones del puesto"
                    className="ml-auto flex gap-2"
                >
                    {anterior !== null ? (
                        <Button variant="outline" asChild>
                            <Link
                                href={show({
                                    ...argumentos,
                                    postulacion: anterior,
                                })}
                            >
                                Anterior
                            </Link>
                        </Button>
                    ) : (
                        <Button variant="outline" disabled>
                            Anterior
                        </Button>
                    )}
                    {siguiente !== null ? (
                        <Button variant="outline" asChild>
                            <Link
                                href={show({
                                    ...argumentos,
                                    postulacion: siguiente,
                                })}
                            >
                                Siguiente
                            </Link>
                        </Button>
                    ) : (
                        <Button variant="outline" disabled>
                            Siguiente
                        </Button>
                    )}
                </nav>
            </div>
        </form>
    );
}

/**
 * Evaluación de una postulación (FR-005 a FR-008, FR-039): una tarjeta por requisito, un solo
 * botón «Guardar» para toda la postulación y navegación entre las del mismo puesto. La
 * versión cambiada por otro miembro se avisa y pide recargar.
 */
export default function EvaluacionDeLaPostulacion(props: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = {
        municipalidad: slug,
        convocatoria: props.convocatoria.id,
    };

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: props.convocatoria.codigo, href: index(argumentos) },
            {
                title: props.postulacion.codigo,
                href: show({
                    ...argumentos,
                    postulacion: props.postulacion.id,
                }),
            },
        ],
    });

    return (
        <>
            <Head title={`Evaluación ${props.postulacion.codigo}`} />
            <Formulario
                key={`${props.postulacion.id}-${props.evaluacion?.version ?? 0}`}
                {...props}
            />
        </>
    );
}
