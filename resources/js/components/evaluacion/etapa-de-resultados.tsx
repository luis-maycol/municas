import { Link, router, useForm, useHttp } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearFechaHora } from '@/lib/fecha';
import { descripcionDelPlazo } from '@/lib/plazo-de-reclamos';
import { ErrorDeSubida, subirDirecto } from '@/lib/subida-directa';
import type { SubidaDirecta } from '@/lib/subida-directa';
import {
    store as generarActa,
    show as verActa,
} from '@/routes/seleccion/actas';
import {
    confirmar,
    show as verEscaneo,
    store as iniciarEscaneo,
} from '@/routes/seleccion/actas/escaneo';
import { store as publicar } from '@/routes/seleccion/publicaciones';
import { index as verReclamos } from '@/routes/seleccion/reclamos';
import type { EtapaDelPanel } from '@/types/evaluacion';

/** Recarga parcial mientras el escaneo está en verificación. */
const ESPERA_DE_VERIFICACION_MS = 2000;

type Argumentos = { municipalidad: string; convocatoria: number };

type Paso = { clave: string; titulo: string; hecho: boolean; detalle: string };

type RespuestaDeEscaneo = {
    documento: { id: number; estado: string };
    url: string;
    headers: Record<string, string>;
};

/** Los cinco pasos de una etapa, en orden, con lo que ya se hizo. */
export function pasosDeLaEtapa(etapa: EtapaDelPanel): Paso[] {
    const { acta, publicacion_vigente: publicacion } = etapa;
    const escaneo = acta?.escaneo ?? null;
    const avanceCompleto =
        etapa.avance.total > 0 && etapa.avance.evaluadas === etapa.avance.total;

    return [
        {
            clave: 'evaluacion',
            titulo: 'Evaluación',
            hecho: avanceCompleto,
            detalle: `${etapa.avance.evaluadas} de ${etapa.avance.total} evaluadas`,
        },
        {
            clave: 'acta',
            titulo: 'Acta',
            hecho: acta?.vigente === true,
            detalle: acta
                ? `N.° ${acta.numero}${acta.vigente ? '' : ' (desactualizada)'}`
                : 'Sin generar',
        },
        {
            clave: 'escaneo',
            titulo: 'Escaneo firmado',
            hecho: escaneo?.estado === 'verificado',
            detalle: escaneo
                ? escaneo.estado === 'verificado'
                    ? 'Verificado'
                    : escaneo.estado === 'rechazado'
                      ? 'Rechazado'
                      : 'En verificación'
                : 'Sin subir',
        },
        {
            clave: 'publicacion',
            titulo: 'Publicación',
            hecho: publicacion !== null,
            detalle: publicacion
                ? `N.° ${publicacion.numero}, ${formatearFechaHora(publicacion.publicada_en)}`
                : 'Sin publicar',
        },
        {
            clave: 'reclamos',
            titulo: 'Plazo de reclamos',
            hecho: publicacion?.reclamos_fin_en != null,
            detalle:
                publicacion?.reclamos_inicio_en && publicacion.reclamos_fin_en
                    ? descripcionDelPlazo(
                          publicacion.reclamos_inicio_en,
                          publicacion.reclamos_fin_en,
                      )
                    : 'Sin definir',
        },
    ];
}

/**
 * Acta, escaneo firmado y publicación de una etapa (FR-016 a FR-024). Cada botón se deshabilita
 * con el motivo escrito debajo (nunca solo en gris), y los errores se anuncian con `role="alert"`.
 * El escaneo va directo al almacenamiento con la URL prefirmada: el PDF no pasa por PHP.
 */
export default function EtapaDeResultados({
    etapa,
    argumentos,
    maximoBytes,
    esRrhh,
}: {
    etapa: EtapaDelPanel;
    argumentos: Argumentos;
    maximoBytes: number;
    esRrhh: boolean;
}) {
    const { acta } = etapa;
    const pasos = pasosDeLaEtapa(etapa);

    return (
        <div className="grid gap-4 border-t border-border pt-4">
            <h3 className="text-etiqueta font-semibold">Acta y publicación</h3>

            <ol className="grid gap-2 text-ayuda">
                {pasos.map((paso) => (
                    <li key={paso.clave} className="flex flex-wrap gap-x-2">
                        <span className="font-semibold">{paso.titulo}:</span>
                        <span>
                            {paso.hecho ? 'Listo' : 'Pendiente'} ·{' '}
                            {paso.detalle}
                        </span>
                    </li>
                ))}
            </ol>

            <p className="text-ayuda" role="status">
                <span className="font-semibold">Reclamos:</span>{' '}
                {etapa.reclamos.presentados === 0
                    ? 'ninguno por resolver'
                    : etapa.reclamos.presentados === 1
                      ? '1 por resolver'
                      : `${etapa.reclamos.presentados} por resolver`}
                {etapa.reclamos.fundados_sin_publicar > 0 &&
                    ` · ${etapa.reclamos.fundados_sin_publicar} fundado${etapa.reclamos.fundados_sin_publicar === 1 ? '' : 's'} con corrección sin publicar`}
                {' · '}
                <Link
                    href={verReclamos(argumentos)}
                    className="rounded-sm font-semibold underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    Ver reclamos
                </Link>
            </p>

            {esRrhh ? (
                <div className="grid gap-4">
                    <GenerarActa etapa={etapa} argumentos={argumentos} />
                    {acta && (
                        <Escaneo
                            etapa={etapa}
                            argumentos={argumentos}
                            maximoBytes={maximoBytes}
                        />
                    )}
                    <Publicar
                        key={`${etapa.acta?.id ?? 0}-${etapa.publicacion_vigente?.numero ?? 0}`}
                        etapa={etapa}
                        argumentos={argumentos}
                    />
                </div>
            ) : (
                acta?.pdf_listo && (
                    <Button asChild variant="outline" className="w-fit">
                        <a href={verActa.url({ ...argumentos, acta: acta.id })}>
                            Descargar acta en PDF
                        </a>
                    </Button>
                )
            )}
        </div>
    );
}

function Motivo({ id, texto }: { id: string; texto: string | null }) {
    return texto ? (
        <p id={id} className="text-ayuda text-muted-foreground">
            {texto}
        </p>
    ) : null;
}

function GenerarActa({
    etapa,
    argumentos,
}: {
    etapa: EtapaDelPanel;
    argumentos: Argumentos;
}) {
    const id = useId();
    const formulario = useForm({ etapa: etapa.etapa });
    const { acta, motivos, puede } = etapa;

    function enviar(evento: FormEvent) {
        evento.preventDefault();
        formulario.post(generarActa.url(argumentos), { preserveScroll: true });
    }

    return (
        <form onSubmit={enviar} className="grid gap-2" noValidate>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    disabled={!puede.generar_acta || formulario.processing}
                    aria-describedby={`${id}-motivo`}
                    className="w-fit"
                >
                    {formulario.processing && <Spinner />}
                    {acta ? 'Generar acta nueva' : 'Generar acta'}
                </Button>
                {acta?.pdf_listo && (
                    <Button asChild variant="outline">
                        <a href={verActa.url({ ...argumentos, acta: acta.id })}>
                            Descargar acta N.° {acta.numero}
                        </a>
                    </Button>
                )}
            </div>
            {acta && !acta.pdf_listo && (
                <p role="status" className="text-ayuda">
                    El PDF del acta se está generando.
                </p>
            )}
            <Motivo id={`${id}-motivo`} texto={motivos.generar_acta} />
            <InputError role="alert" message={formulario.errors.etapa} />
        </form>
    );
}

function Escaneo({
    etapa,
    argumentos,
    maximoBytes,
}: {
    etapa: EtapaDelPanel;
    argumentos: Argumentos;
    maximoBytes: number;
}) {
    const id = useId();
    const acta = etapa.acta;
    const http = useHttp<
        { nombre: string; tamano_bytes: number },
        RespuestaDeEscaneo
    >({ nombre: '', tamano_bytes: 0 });
    const confirmacion = useHttp<Record<string, never>, { estado: string }>({});
    const [archivo, setArchivo] = useState<File | null>(null);
    const [avance, setAvance] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const subida = useRef<SubidaDirecta | null>(null);
    const megas = Math.floor(maximoBytes / 1048576);
    const enVerificacion =
        acta?.escaneo != null && acta.escaneo.estado === 'en_verificacion';

    useEffect(() => {
        if (!enVerificacion) {
            return;
        }

        const espera = window.setTimeout(
            () => router.reload({ only: ['etapas'] }),
            ESPERA_DE_VERIFICACION_MS,
        );

        return () => window.clearTimeout(espera);
    }, [enVerificacion, acta?.escaneo?.estado]);

    if (acta === null) {
        return null;
    }

    async function enviar(evento: FormEvent) {
        evento.preventDefault();
        setError(null);

        if (acta === null) {
            return;
        }

        if (archivo === null) {
            setError('Falta elegir el escaneo del acta firmada, en PDF.');

            return;
        }

        if (archivo.size > maximoBytes) {
            setError(`El archivo supera el tamaño máximo de ${megas} MB.`);

            return;
        }

        const ruta = { ...argumentos, acta: acta.id };
        http.transform(() => ({
            nombre: archivo.name,
            tamano_bytes: archivo.size,
        }));

        let destino: RespuestaDeEscaneo | undefined;

        try {
            destino = await http.post(iniciarEscaneo.url(ruta));
        } catch {
            setError(
                http.errors.nombre ??
                    http.errors.tamano_bytes ??
                    'No se pudo preparar la subida. Conviene recargar la página e intentar de nuevo.',
            );

            return;
        }

        if (destino === undefined) {
            return;
        }

        try {
            setAvance(0);
            subida.current = subirDirecto(archivo, destino, {
                alAvanzar: setAvance,
            });
            await subida.current.promesa;
        } catch (falla) {
            setAvance(null);
            setError(
                falla instanceof ErrorDeSubida
                    ? falla.message
                    : 'No se pudo subir el archivo. Se puede reintentar.',
            );

            return;
        } finally {
            subida.current = null;
        }

        try {
            await confirmacion.post(
                confirmar.url({ ...ruta, documento: destino.documento.id }),
            );
            setArchivo(null);
            router.reload({ only: ['etapas'] });
        } catch {
            setError(
                'No se pudo confirmar el escaneo. Se puede volver a subir el escaneo o generar el acta de nuevo.',
            );
        } finally {
            setAvance(null);
        }
    }

    const subiendo = avance !== null || http.processing;
    const bloqueado = !etapa.puede.subir_escaneo || subiendo;
    const escaneo = acta.escaneo;

    return (
        <form onSubmit={enviar} noValidate className="grid gap-2">
            <Label htmlFor={`${id}-archivo`}>
                Escaneo del acta firmada (PDF, hasta {megas} MB)
            </Label>
            <input
                id={`${id}-archivo`}
                type="file"
                accept="application/pdf,.pdf"
                disabled={!etapa.puede.subir_escaneo}
                onChange={(e) => setArchivo(e.target.files?.[0] ?? null)}
                aria-invalid={error ? true : undefined}
                aria-describedby={`${id}-error ${id}-motivo`}
                className="text-cuerpo file:mr-3 file:rounded-lg file:border file:border-input file:bg-background file:px-3 file:py-2 file:text-etiqueta file:font-semibold"
            />
            <div className="flex flex-wrap items-center gap-2">
                <Button type="submit" disabled={bloqueado} className="w-fit">
                    {subiendo && <Spinner />}
                    {escaneo ? 'Reemplazar escaneo' : 'Subir escaneo'}
                </Button>
                {escaneo && escaneo.estado === 'verificado' && (
                    <Button asChild variant="outline">
                        <a
                            href={verEscaneo.url({
                                ...argumentos,
                                acta: acta.id,
                            })}
                        >
                            Ver escaneo
                        </a>
                    </Button>
                )}
            </div>
            {avance !== null && (
                <progress
                    value={avance}
                    max={100}
                    aria-label="Avance de la subida del escaneo"
                    className="w-full"
                />
            )}
            {escaneo?.estado === 'en_verificacion' && (
                <p role="status" className="text-ayuda">
                    Verificando el escaneo…
                </p>
            )}
            {escaneo?.estado === 'rechazado' && (
                <p role="alert" className="text-ayuda text-danger">
                    {escaneo.motivo ?? 'El escaneo fue rechazado.'} Sube otro
                    archivo.
                </p>
            )}
            <Motivo id={`${id}-motivo`} texto={etapa.motivos.subir_escaneo} />
            <InputError
                id={`${id}-error`}
                role="alert"
                message={error ?? undefined}
            />
        </form>
    );
}

function Publicar({
    etapa,
    argumentos,
}: {
    etapa: EtapaDelPanel;
    argumentos: Argumentos;
}) {
    const id = useId();
    const sugerido = etapa.plazo_sugerido;
    const formulario = useForm<{
        etapa: string;
        acta_id: number | null;
        reclamos_inicio?: string;
        reclamos_fin?: string;
    }>({
        etapa: etapa.etapa,
        acta_id: etapa.acta?.id ?? null,
        ...(sugerido
            ? {
                  reclamos_inicio: sugerido.inicio,
                  reclamos_fin: sugerido.fin,
              }
            : {}),
    });
    const errores = Object.entries(formulario.errors)
        .filter(([campo, mensaje]) => {
            return Boolean(mensaje) && !campo.startsWith('reclamos_');
        })
        .map(([, mensaje]) => mensaje as string);
    const erroresDelPlazo: Record<string, string | undefined> =
        formulario.errors;

    function enviar(evento: FormEvent) {
        evento.preventDefault();
        formulario.post(publicar.url(argumentos), { preserveScroll: true });
    }

    return (
        <form onSubmit={enviar} noValidate className="grid gap-2">
            {sugerido && (
                <fieldset className="grid gap-3 sm:grid-cols-2">
                    <legend className="mb-1 text-etiqueta font-semibold">
                        Plazo de reclamos (hora de Lima)
                    </legend>
                    {(
                        [
                            ['reclamos_inicio', 'Empieza'],
                            [
                                'reclamos_fin',
                                'Termina (último minuto incluido)',
                            ],
                        ] as const
                    ).map(([campo, etiqueta]) => (
                        <div key={campo} className="grid gap-1">
                            <Label htmlFor={`${id}-${campo}`}>{etiqueta}</Label>
                            <input
                                id={`${id}-${campo}`}
                                type="datetime-local"
                                name={campo}
                                step={60}
                                required
                                value={formulario.data[campo] ?? ''}
                                onChange={(e) =>
                                    formulario.setData(campo, e.target.value)
                                }
                                aria-invalid={
                                    erroresDelPlazo[campo] ? true : undefined
                                }
                                aria-describedby={`${id}-${campo}-error`}
                                className="min-h-11 rounded-lg border border-input bg-background px-3 py-2 text-cuerpo"
                            />
                            <InputError
                                id={`${id}-${campo}-error`}
                                role="alert"
                                message={erroresDelPlazo[campo]}
                            />
                        </div>
                    ))}
                    <p className="text-ayuda text-muted-foreground sm:col-span-2">
                        Propuesta: el día siguiente, de 08:00 a 11:59. Puede
                        cambiarse; debe empezar después de este momento.
                    </p>
                </fieldset>
            )}
            <Button
                type="submit"
                disabled={!etapa.puede.publicar || formulario.processing}
                aria-describedby={`${id}-motivo`}
                className="w-fit"
            >
                {formulario.processing && <Spinner />}
                Publicar resultados
            </Button>
            <Motivo id={`${id}-motivo`} texto={etapa.motivos.publicar} />
            {errores.map((mensaje) => (
                <InputError key={mensaje} role="alert" message={mensaje} />
            ))}
        </form>
    );
}
