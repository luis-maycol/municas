import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Info, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import IndicadorDePasos from '@/components/postulacion/indicador-de-pasos';
import AvisoDeRetiro from '@/components/postulacion/aviso-de-retiro';
import ExpedienteEnviado from '@/components/postulacion/expediente-enviado';
import PasoConfirmacion from '@/components/postulacion/paso-confirmacion';
import PasoDatos from '@/components/postulacion/paso-datos';
import PasoDeclaraciones from '@/components/postulacion/paso-declaraciones';
import PasoExpediente from '@/components/postulacion/paso-expediente';
import PasoPuesto from '@/components/postulacion/paso-puesto';
import PasoRevision from '@/components/postulacion/paso-revision';
import CuentaRegresiva from '@/components/portal/cuenta-regresiva';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { bonificacionesDeclaradas } from '@/lib/bonificaciones';
import { iniciarCuentaRegresiva } from '@/lib/cuenta-regresiva';
import { finDePlazo } from '@/lib/fecha';
import {
    declaracionesAceptadas,
    faltantesParaEnviar,
    pasoHabilitado,
    PASOS,
    resumenDeRequisitos,
} from '@/lib/pasos-del-asistente';
import type { Paso } from '@/lib/pasos-del-asistente';
import portal from '@/routes/portal';
import { show } from '@/routes/postulacion';
import type {
    PropsDelAsistente,
    RutaDeLaConvocatoria,
} from '@/types/postulacion';

const MINUTO_MS = 60_000;

/** Errores del envío y del inicio que se resumen arriba del paso (FR-038). */
const CAMPOS_CON_RESUMEN = [
    'plazo',
    'revision',
    'completitud',
    'aceptaciones',
    'puesto_id',
];

const TITULOS: Record<Paso, string> = {
    puesto: 'Elige el puesto',
    datos: 'Revisa tus datos',
    declaraciones: 'Declaraciones juradas',
    expediente: 'Tu expediente',
    revision: 'Revisa y envía',
    confirmacion: 'Confirmación',
};

/**
 * Aviso de los últimos minutos antes del cierre (FR-005) con la hora del servidor, en una región
 * `aria-live="polite"` que solo cambia una vez: no interrumpe cada segundo.
 */
function AvisoDeCierre({
    cierre,
    horaServidor,
    minutos,
}: {
    cierre: string;
    horaServidor: string;
    minutos: number;
}) {
    const [cerca, setCerca] = useState(false);

    useEffect(() => {
        const cuenta = iniciarCuentaRegresiva({
            horaServidor,
            objetivo: cierre,
            textoAlTerminar: '',
            alCambiar: ({ restanteMs }) =>
                setCerca(restanteMs > 0 && restanteMs <= minutos * MINUTO_MS),
        });

        return cuenta.detener;
    }, [cierre, horaServidor, minutos]);

    return (
        <div aria-live="polite">
            {cerca && (
                <Alert className="border-transparent bg-warning-soft text-warning">
                    <TriangleAlert aria-hidden="true" />
                    <AlertTitle>Quedan menos de {minutos} minutos</AlertTitle>
                    <AlertDescription className="text-warning">
                        Envía tu postulación cuanto antes. Lo que no envíes
                        antes del cierre no se tomará en cuenta.
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}

/**
 * Asistente de postulación (FR-001, FR-005, FR-038, R-97): Puesto → Datos → Declaraciones →
 * Expediente → Revisión → Confirmación. El avance vive en el servidor (nada en el navegador); la
 * cuenta regresiva usa la hora del servidor. Al cambiar de paso, el foco va a su encabezado.
 */
export default function Asistente({
    convocatoria,
    disponibilidad,
    puestos,
    postulacion,
    perfil,
    sustentos,
    expediente,
    textos_legales: textosLegales,
    limites,
    paso,
    aviso_cierre_minutos: minutosDeAviso,
    hora_servidor: horaServidor,
}: PropsDelAsistente) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const ruta: RutaDeLaConvocatoria = [
        convocatoria.municipalidad.slug,
        convocatoria.id,
    ];
    const estado = {
        puestoElegido: postulacion !== null,
        enviada: postulacion?.version_vigente != null,
    };
    const puesto = puestos.find(({ id }) => id === postulacion?.puesto_id);
    const borrador = postulacion?.borrador ?? {
        respuestas: {},
        bonificaciones: [],
        declaraciones: [],
    };
    const declaradas = bonificacionesDeclaradas(
        convocatoria.bonificaciones,
        borrador.bonificaciones,
    );
    // Los de una bonificación que ya no cuenta no se envían ni bloquean el envío.
    const sustentosDelExpediente = sustentos.filter(
        ({ bonificacion }) =>
            bonificacion === null ||
            declaradas.some(({ tipo }) => tipo === bonificacion),
    );
    const declaracionesRequeridas = [
        ...textosLegales
            .filter(({ tipo }) => tipo === 'declaracion_ley')
            .map(({ tipo, id, sha256, titulo }) => ({
                tipo,
                referencia: id,
                sha256,
                titulo,
            })),
        ...convocatoria.formatos.map(({ id, sha256, nombre }) => ({
            tipo: 'formato_convocatoria',
            referencia: id,
            sha256,
            titulo: nombre,
        })),
        ...textosLegales
            .filter(({ tipo }) => tipo === 'consentimiento_datos')
            .map(({ tipo, id, sha256, titulo }) => ({
                tipo,
                referencia: id,
                sha256,
                titulo,
            })),
    ];
    const faltantes = faltantesParaEnviar({
        identidad: perfil,
        requisitos: puesto?.requisitos ?? [],
        borrador,
        bonificaciones: declaradas,
        sustentos: sustentosDelExpediente,
        declaracionesRequeridas,
    });
    const errores = CAMPOS_CON_RESUMEN.filter((campo) => errors[campo]).map(
        (campo) => errors[campo],
    );
    const encabezado = useRef<HTMLHeadingElement>(null);
    const pasoAnterior = useRef(paso);
    const etiqueta = PASOS.find((item) => item.paso === paso)?.etiqueta;
    const cierre = convocatoria.postulacion_cierre_en;
    const enPostulacion = convocatoria.estado_efectivo === 'en_postulacion';
    // Cerrada la postulación, la versión enviada reemplaza al asistente: nunca se muestra el
    // borrador sin enviar (FR-027).
    const soloLectura =
        expediente !== null &&
        !enPostulacion &&
        convocatoria.estado_efectivo !== 'publicada';

    useEffect(() => {
        if (pasoAnterior.current !== paso) {
            pasoAnterior.current = paso;
            encabezado.current?.focus();
        }
    }, [paso]);

    return (
        <>
            <Head title={`Postulación · ${convocatoria.codigo}`} />

            <div className="grid gap-6">
                <Link
                    href={portal.convocatorias.show(ruta)}
                    className="inline-flex min-h-11 w-fit items-center gap-2 rounded-lg text-etiqueta font-semibold text-primary underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    <ArrowLeft aria-hidden="true" className="size-4" />
                    Volver a la convocatoria
                </Link>

                <header className="grid gap-1">
                    <p className="text-etiqueta font-semibold text-muted-foreground">
                        {convocatoria.municipalidad.razon_social}
                    </p>
                    <h1 className="text-titulo-pagina font-bold tracking-tight">
                        Postulación a {convocatoria.codigo}
                    </h1>
                    {postulacion && (
                        <p className="text-ayuda text-muted-foreground">
                            Código de tu postulación:{' '}
                            <span className="font-mono font-semibold text-foreground">
                                {postulacion.codigo}
                            </span>
                        </p>
                    )}
                </header>

                {!soloLectura &&
                    !disponibilidad.puede_postular &&
                    disponibilidad.motivo && (
                        <Alert variant="destructive">
                            <TriangleAlert aria-hidden="true" />
                            <AlertTitle>
                                No puedes enviar postulaciones ahora
                            </AlertTitle>
                            <AlertDescription>
                                {disponibilidad.motivo}
                            </AlertDescription>
                        </Alert>
                    )}

                {enPostulacion && cierre && (
                    <div className="grid gap-3">
                        <CuentaRegresiva
                            horaServidor={horaServidor}
                            objetivo={cierre}
                            modo="cierre"
                        />
                        <p className="text-ayuda text-muted-foreground">
                            La postulación cierra el {finDePlazo(cierre)} (hora
                            de Lima), según la hora del servidor.
                        </p>
                        <AvisoDeCierre
                            cierre={cierre}
                            horaServidor={horaServidor}
                            minutos={minutosDeAviso}
                        />
                    </div>
                )}

                {postulacion?.cambios_sin_enviar && enPostulacion && (
                    <Alert>
                        <Info aria-hidden="true" />
                        <AlertTitle>Tienes cambios sin enviar</AlertTitle>
                        <AlertDescription>
                            <p>
                                Lo que vale sigue siendo la versión{' '}
                                {postulacion.version_vigente?.numero ?? 1} que
                                ya enviaste. Tus cambios no cuentan hasta que
                                envíes la corrección.
                            </p>
                            <Button asChild size="sm" className="mt-2">
                                <Link
                                    href={show(ruta, {
                                        query: { paso: 'revision' },
                                    })}
                                >
                                    Enviar corrección
                                </Link>
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                {postulacion?.cambios_sin_enviar && !enPostulacion && (
                    <Alert>
                        <Info aria-hidden="true" />
                        <AlertTitle>
                            Tus cambios no enviados no se tomaron en cuenta
                        </AlertTitle>
                        <AlertDescription>
                            La convocatoria ya cerró. Vale la versión{' '}
                            {postulacion.version_vigente?.numero ?? 1} que
                            enviaste.
                        </AlertDescription>
                    </Alert>
                )}

                {postulacion && (
                    <AvisoDeRetiro
                        estado={postulacion.estado}
                        enPlazo={enPostulacion}
                        paso={soloLectura ? 'revision' : paso}
                    />
                )}

                {soloLectura && postulacion && (
                    <ExpedienteEnviado
                        ruta={ruta}
                        codigo={postulacion.codigo}
                        estado={postulacion.estado}
                        estadoDeLaConvocatoria={convocatoria.estado_etiqueta}
                        expediente={expediente}
                    />
                )}

                {!soloLectura && (
                    <>
                        <IndicadorDePasos
                            actual={paso}
                            habilitado={(destino) =>
                                pasoHabilitado(destino, estado)
                            }
                            hrefDe={(destino) =>
                                show.url(ruta, { query: { paso: destino } })
                            }
                        />

                        {errores.length > 0 && (
                            <div
                                role="alert"
                                className="grid gap-1 rounded-xl border border-transparent bg-danger-soft p-5 text-danger"
                            >
                                <p className="text-etiqueta font-semibold">
                                    No pudimos continuar
                                </p>
                                <ul className="grid list-disc gap-1 pl-5 text-cuerpo">
                                    {errores.map((error) => (
                                        <li key={error}>{error}</li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        <section
                            aria-labelledby="titulo-del-paso"
                            className="grid gap-5"
                        >
                            <h2
                                id="titulo-del-paso"
                                ref={encabezado}
                                tabIndex={-1}
                                className="text-titulo-tarjeta font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span className="sr-only">{etiqueta}: </span>
                                {TITULOS[paso]}
                            </h2>

                            {paso === 'puesto' && (
                                <PasoPuesto
                                    ruta={ruta}
                                    puestos={puestos}
                                    postulacion={postulacion}
                                    puedePostular={
                                        disponibilidad.puede_postular
                                    }
                                    editable={enPostulacion}
                                />
                            )}

                            {paso === 'datos' && (
                                <PasoDatos ruta={ruta} perfil={perfil} />
                            )}

                            {paso === 'declaraciones' && postulacion && (
                                <PasoDeclaraciones
                                    key={postulacion.revision}
                                    ruta={ruta}
                                    postulacion={postulacion}
                                    textos={textosLegales}
                                    formatos={convocatoria.formatos}
                                    editable={enPostulacion}
                                />
                            )}

                            {paso === 'expediente' && postulacion && puesto && (
                                <PasoExpediente
                                    ruta={ruta}
                                    puesto={puesto}
                                    postulacion={postulacion}
                                    perfil={perfil}
                                    sustentos={sustentos}
                                    limites={limites}
                                    bonificaciones={convocatoria.bonificaciones}
                                    editable={enPostulacion}
                                />
                            )}

                            {paso === 'revision' && postulacion && (
                                <PasoRevision
                                    ruta={ruta}
                                    postulacion={postulacion}
                                    puesto={puesto}
                                    perfil={perfil}
                                    faltantes={faltantes}
                                    resumen={resumenDeRequisitos({
                                        requisitos: puesto?.requisitos ?? [],
                                        borrador,
                                        sustentos: sustentosDelExpediente,
                                    })}
                                    bonificaciones={declaradas.map(
                                        ({ etiqueta }) => etiqueta,
                                    )}
                                    ofreceBonificaciones={
                                        convocatoria.bonificaciones
                                            .discapacidad ||
                                        convocatoria.bonificaciones.ffaa
                                    }
                                    aceptadas={declaracionesAceptadas(
                                        declaracionesRequeridas,
                                        borrador.declaraciones,
                                    )}
                                    puedePostular={
                                        disponibilidad.puede_postular
                                    }
                                />
                            )}

                            {paso === 'confirmacion' &&
                                postulacion?.version_vigente && (
                                    <PasoConfirmacion
                                        ruta={ruta}
                                        postulacion={postulacion}
                                        version={postulacion.version_vigente}
                                        editable={enPostulacion}
                                    />
                                )}
                        </section>
                    </>
                )}
            </div>
        </>
    );
}
