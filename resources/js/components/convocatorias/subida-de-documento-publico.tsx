import { router, useHttp } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import AvisoDocumentoPublico from '@/components/convocatorias/aviso-documento-publico';
import InputError from '@/components/input-error';
import { Campo } from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { ErrorDeSubida, subirDirecto } from '@/lib/subida-directa';
import type { SubidaDirecta } from '@/lib/subida-directa';
import { confirmar, store } from '@/routes/rrhh/documentos';

type RespuestaDeSubida = {
    documento_id: number;
    url: string;
    headers: Record<string, string>;
    vence_en: string;
};

/** Tipos de documento que se publican con un comunicado (FR-016). */
export type TipoDeDocumentoPublico =
    | 'sustento_prorroga'
    | 'sustento_cancelacion'
    | 'adjunto_comunicado';

/** Recarga parcial mientras un documento está en verificación. */
const ESPERA_DE_VERIFICACION_MS = 2000;

/**
 * Subida de un PDF que se publica con un comunicado (sustento de prórroga o de cancelación,
 * adjunto de un comunicado), directo al almacenamiento con la URL prefirmada: el PDF nunca pasa
 * por el servidor de la aplicación (R-67, Regla 4). Avisa que el documento será público. Al
 * confirmar queda en verificación y la página consulta su estado con recargas parciales.
 */
export default function SubidaDeDocumentoPublico({
    slug,
    convocatoriaId,
    tipo,
    titulo,
    ayudaDelNombre,
    maximoBytes,
    hayPendientes,
}: {
    slug: string;
    convocatoriaId: number;
    tipo: TipoDeDocumentoPublico;
    titulo: string;
    ayudaDelNombre: string;
    maximoBytes: number;
    hayPendientes: boolean;
}) {
    const id = useId();
    const argumentos = { municipalidad: slug, convocatoria: convocatoriaId };
    const http = useHttp<
        { tipo: string; nombre: string; tamano_bytes: number },
        RespuestaDeSubida
    >({ tipo, nombre: '', tamano_bytes: 0 });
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
            setError('Falta elegir el archivo PDF.');

            return;
        }

        if (archivo.size > maximoBytes) {
            setError(`El archivo supera el tamaño máximo de ${megas} MB.`);

            return;
        }

        http.transform((datos) => ({ ...datos, tamano_bytes: archivo.size }));

        let destino: RespuestaDeSubida | undefined;

        try {
            destino = await http.post(store.url(argumentos));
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
            aria-labelledby={`${id}-titulo`}
        >
            <p id={`${id}-titulo`} className="text-etiqueta font-semibold">
                {titulo}
            </p>
            <AvisoDocumentoPublico />
            <Campo
                id={`${id}-nombre`}
                etiqueta="Nombre visible"
                ayuda={ayudaDelNombre}
                error={http.errors.nombre}
            >
                {(describedBy) => (
                    <Input
                        id={`${id}-nombre`}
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
                <Label htmlFor={`${id}-archivo`}>
                    Archivo PDF (hasta {megas} MB)
                </Label>
                <input
                    id={`${id}-archivo`}
                    type="file"
                    accept="application/pdf,.pdf"
                    onChange={(e) => setArchivo(e.target.files?.[0] ?? null)}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={`${id}-archivo-error`}
                    className="text-cuerpo file:mr-3 file:rounded-lg file:border file:border-input file:bg-background file:px-3 file:py-2 file:text-etiqueta file:font-semibold"
                />
                <InputError
                    id={`${id}-archivo-error`}
                    role="alert"
                    message={error ?? http.errors.tamano_bytes}
                />
            </div>
            {avance !== null && (
                <div className="grid gap-2">
                    <label
                        htmlFor={`${id}-avance`}
                        className="text-etiqueta font-semibold"
                    >
                        Avance de la subida: {avance} %
                    </label>
                    <progress
                        id={`${id}-avance`}
                        value={avance}
                        max={100}
                        className="h-2 w-full accent-primary"
                    />
                </div>
            )}
            {hayPendientes && (
                <p
                    className="text-ayuda text-muted-foreground"
                    aria-live="polite"
                >
                    Hay un documento en verificación. Aparecerá para elegirlo
                    cuando termine la verificación.
                </p>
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
                    {error ? 'Reintentar subida' : 'Subir PDF'}
                </Button>
            </div>
        </form>
    );
}
