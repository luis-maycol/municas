import { Form, router, useHttp } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import AvisoDocumentoPublico from '@/components/convocatorias/aviso-documento-publico';
import CamposDeEtapasPosteriores from '@/components/convocatorias/campos-de-etapas-posteriores';
import GrupoDeFormulario, {
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import InputError from '@/components/input-error';
import {
    CLASE_AREA_DE_TEXTO,
    CLASE_SELECT,
    Campo,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { ErrorDeSubida, subirDirecto } from '@/lib/subida-directa';
import type { SubidaDirecta } from '@/lib/subida-directa';
import { confirmar, store as subirDocumento } from '@/routes/rrhh/documentos';
import { store } from '@/routes/rrhh/prorrogas';
import type {
    CronogramaDelFormulario,
    DocumentoDelPanel,
} from '@/types/convocatorias';

type RespuestaDeSubida = {
    documento_id: number;
    url: string;
    headers: Record<string, string>;
    vence_en: string;
};

/** Recarga parcial mientras un sustento está en verificación. */
const ESPERA_DE_VERIFICACION_MS = 2000;

type Argumentos = { municipalidad: string; convocatoria: number };

/**
 * Subida del sustento de la prórroga (R-67): directo al almacenamiento con la URL prefirmada;
 * el PDF nunca pasa por el servidor de la aplicación. Al confirmar, el documento queda en
 * verificación y la página consulta su estado con recargas parciales.
 */
function SubidaDeSustento({
    argumentos,
    maximoBytes,
    hayPendientes,
}: {
    argumentos: Argumentos;
    maximoBytes: number;
    hayPendientes: boolean;
}) {
    const http = useHttp<
        { tipo: string; nombre: string; tamano_bytes: number },
        RespuestaDeSubida
    >({ tipo: 'sustento_prorroga', nombre: '', tamano_bytes: 0 });
    const [archivo, setArchivo] = useState<File | null>(null);
    const [avance, setAvance] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const subida = useRef<SubidaDirecta | null>(null);
    const megas = Math.floor(maximoBytes / 1048576);

    useEffect(() => {
        if (!hayPendientes) {
            return;
        }

        const espera = window.setTimeout(
            () => router.reload({ only: ['documentos'] }),
            ESPERA_DE_VERIFICACION_MS,
        );

        return () => window.clearTimeout(espera);
    }, [hayPendientes]);

    async function enviar(evento: FormEvent) {
        evento.preventDefault();
        setError(null);

        if (archivo === null) {
            setError('Falta elegir el archivo PDF del sustento.');

            return;
        }

        if (archivo.size > maximoBytes) {
            setError(`El archivo supera el tamaño máximo de ${megas} MB.`);

            return;
        }

        http.transform((datos) => ({ ...datos, tamano_bytes: archivo.size }));

        let destino: RespuestaDeSubida | undefined;

        try {
            destino = await http.post(subirDocumento.url(argumentos));
        } catch {
            setError(
                'No se pudo preparar la subida. Hay que recargar la página e intentarlo de nuevo.',
            );

            return;
        }

        if (destino === undefined) {
            return;
        }

        const { documento_id: documentoId } = destino;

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

        router.post(
            confirmar.url({ ...argumentos, documento: documentoId }),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setAvance(null);
                    setArchivo(null);
                    http.reset();
                },
                onError: (errores) => {
                    setAvance(null);
                    setError(Object.values(errores)[0] ?? null);
                },
            },
        );
    }

    const subiendo = avance !== null || http.processing;

    return (
        <form
            onSubmit={enviar}
            noValidate
            className="grid gap-4 rounded-lg border border-border p-4"
            aria-labelledby="sustento-titulo"
        >
            <p id="sustento-titulo" className="text-etiqueta font-semibold">
                Subir un sustento
            </p>
            <AvisoDocumentoPublico />
            <Campo
                id="sustento-nombre"
                etiqueta="Nombre visible"
                ayuda="Por ejemplo, «Resolución de prórroga». Se publica con el comunicado."
                error={http.errors.nombre}
            >
                {(describedBy) => (
                    <Input
                        id="sustento-nombre"
                        value={http.data.nombre}
                        onChange={(e) => http.setData('nombre', e.target.value)}
                        maxLength={150}
                        required
                        aria-invalid={http.errors.nombre ? true : undefined}
                        aria-describedby={describedBy}
                    />
                )}
            </Campo>
            <div className="grid gap-2">
                <Label htmlFor="sustento-archivo">
                    Archivo PDF (hasta {megas} MB)
                </Label>
                <input
                    id="sustento-archivo"
                    type="file"
                    accept="application/pdf,.pdf"
                    onChange={(e) => setArchivo(e.target.files?.[0] ?? null)}
                    aria-invalid={error ? true : undefined}
                    aria-describedby="sustento-archivo-error"
                    className="text-cuerpo file:mr-3 file:rounded-lg file:border file:border-input file:bg-background file:px-3 file:py-2 file:text-etiqueta file:font-semibold"
                />
                <InputError
                    id="sustento-archivo-error"
                    role="alert"
                    message={error ?? http.errors.tamano_bytes}
                />
            </div>
            {avance !== null && (
                <div className="grid gap-2">
                    <label
                        htmlFor="sustento-avance"
                        className="text-etiqueta font-semibold"
                    >
                        Avance de la subida: {avance} %
                    </label>
                    <progress
                        id="sustento-avance"
                        value={avance}
                        max={100}
                        className="h-2 w-full accent-primary"
                    />
                </div>
            )}
            <div className="flex flex-wrap gap-2">
                {avance !== null && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => subida.current?.cancelar()}
                    >
                        Cancelar subida
                    </Button>
                )}
                <Button type="submit" variant="outline" disabled={subiendo}>
                    {subiendo && <Spinner />}
                    {error ? 'Reintentar subida' : 'Subir sustento'}
                </Button>
            </div>
        </form>
    );
}

/**
 * «Registrar prórroga» (FR-022 a FR-024, R-74): cierre nuevo como último minuto incluido,
 * motivo, sustento en PDF verificado y etapas posteriores ajustadas. Con `reapertura`, la misma
 * prórroga devuelve la convocatoria cerrada a «En postulación». El servidor decide con la hora
 * de la BD que el cierre no se adelante.
 */
export default function FormularioProrroga({
    slug,
    convocatoriaId,
    version,
    cronograma,
    documentos,
    maximoBytes,
    reapertura,
    motivoSoloLectura,
}: {
    slug: string;
    convocatoriaId: number;
    version: number;
    cronograma: CronogramaDelFormulario;
    documentos: DocumentoDelPanel[];
    maximoBytes: number;
    reapertura: boolean;
    motivoSoloLectura?: string;
}) {
    const argumentos = { municipalidad: slug, convocatoria: convocatoriaId };
    const sustentos = documentos.filter(
        (documento) => documento.tipo === 'sustento_prorroga',
    );
    const verificados = sustentos.filter((documento) => documento.vigente);
    const hayPendientes = sustentos.some(
        (documento) => documento.estado === 'pendiente',
    );
    const ultimo = verificados.at(-1);

    return (
        <div className={CLASE_FORMULARIO_DEL_PANEL}>
            <GrupoDeFormulario
                titulo={
                    reapertura ? 'Reabrir la postulación' : 'Registrar prórroga'
                }
                descripcion={
                    reapertura
                        ? 'La municipalidad estuvo suspendida durante la postulación y la evaluación curricular aún no empieza: una prórroga reabre la postulación. Se publica un comunicado con el cierre anterior y el nuevo.'
                        : 'El cierre solo se puede mover a una fecha posterior. Se publica un comunicado con el cierre anterior y el nuevo, y el sustento.'
                }
            >
                {motivoSoloLectura === undefined && (
                    <SubidaDeSustento
                        argumentos={argumentos}
                        maximoBytes={maximoBytes}
                        hayPendientes={hayPendientes}
                    />
                )}
                {hayPendientes && (
                    <p
                        className="text-ayuda text-muted-foreground"
                        aria-live="polite"
                    >
                        Hay un sustento en verificación. Aparecerá en la lista
                        cuando termine la verificación.
                    </p>
                )}
            </GrupoDeFormulario>

            <Form
                {...store.form(argumentos)}
                options={{ preserveScroll: true }}
                className="grid gap-6"
            >
                {({ processing, errors: erroresDelServidor }) => {
                    const errors: Record<string, string | undefined> =
                        erroresDelServidor;

                    return (
                        <fieldset
                            disabled={motivoSoloLectura !== undefined}
                            className="grid min-w-0 gap-6"
                        >
                            <input
                                type="hidden"
                                name="version"
                                value={version}
                            />

                            {errors.version && (
                                <Alert variant="destructive">
                                    <AlertDescription>
                                        <p role="alert">{errors.version}</p>
                                    </AlertDescription>
                                </Alert>
                            )}

                            <GrupoDeFormulario titulo="Cierre nuevo">
                                <Campo
                                    id="prorroga-cierre"
                                    etiqueta="Cierre de la postulación (hora de Lima)"
                                    ayuda="Último minuto incluido: 23:59 acepta postulaciones hasta las 23:59:59."
                                    error={errors.cierre_nuevo}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="prorroga-cierre"
                                            name="cierre_nuevo"
                                            type="datetime-local"
                                            required
                                            defaultValue={
                                                cronograma.postulacion_cierre_en ??
                                                ''
                                            }
                                            aria-invalid={
                                                errors.cierre_nuevo
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="prorroga-motivo"
                                    etiqueta="Motivo"
                                    ayuda="Se publica en el comunicado. Máximo 1 000 caracteres."
                                    error={errors.motivo}
                                >
                                    {(describedBy) => (
                                        <textarea
                                            id="prorroga-motivo"
                                            name="motivo"
                                            rows={3}
                                            maxLength={1000}
                                            required
                                            className={CLASE_AREA_DE_TEXTO}
                                            aria-invalid={
                                                errors.motivo ? true : undefined
                                            }
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="prorroga-sustento"
                                    etiqueta="Sustento (PDF verificado)"
                                    error={errors.documento_id}
                                >
                                    {(describedBy) => (
                                        <select
                                            id="prorroga-sustento"
                                            name="documento_id"
                                            required
                                            defaultValue={ultimo?.id ?? ''}
                                            key={ultimo?.id ?? 'sin-sustento'}
                                            className={CLASE_SELECT}
                                            aria-invalid={
                                                errors.documento_id
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={describedBy}
                                        >
                                            <option value="">
                                                {verificados.length === 0
                                                    ? 'Primero hay que subir el sustento'
                                                    : 'Elegir el sustento'}
                                            </option>
                                            {verificados.map((documento) => (
                                                <option
                                                    key={documento.id}
                                                    value={documento.id}
                                                >
                                                    {documento.nombre}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Campo>
                            </GrupoDeFormulario>

                            <p className="text-ayuda text-muted-foreground">
                                Si el cierre nuevo pisa la evaluación
                                curricular, hay que correr también las etapas
                                posteriores para conservar el orden.
                            </p>

                            <CamposDeEtapasPosteriores
                                cronograma={cronograma}
                                errores={errors}
                                prefijo="prorroga"
                            />

                            {motivoSoloLectura === undefined && (
                                <PieDeFormulario>
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        {reapertura
                                            ? 'Reabrir la postulación'
                                            : 'Registrar prórroga'}
                                    </Button>
                                </PieDeFormulario>
                            )}
                        </fieldset>
                    );
                }}
            </Form>
        </div>
    );
}
