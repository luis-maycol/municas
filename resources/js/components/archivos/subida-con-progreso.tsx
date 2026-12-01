import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { huellaDeArchivo, HuellaNoDisponible } from '@/lib/huella-de-archivo';
import { ErrorDeSubida, subirDirecto } from '@/lib/subida-directa';
import type { DestinoDeSubida, SubidaDirecta } from '@/lib/subida-directa';
import { tamanoLegible } from '@/lib/tamano-de-archivo';

export type DestinoConId = DestinoDeSubida & { id: number };

type Props = {
    etiqueta: string;
    /** Tamaño máximo de un archivo. */
    maximoBytes: number;
    /** Espacio que le queda al expediente. */
    restanteBytes: number;
    /** Motivo por el que no se puede subir (p. ej. ya hay 40 archivos), o nulo. */
    bloqueo?: string | null;
    /** Pide la URL prefirmada; devuelve el destino o el mensaje de error. */
    preparar: (archivo: File, huella: string) => Promise<DestinoConId | string>;
    /** Avisa que terminó el `PUT`; devuelve el mensaje de error o nulo. */
    confirmar: (id: number) => Promise<string | null>;
    alTerminar: () => void;
};

/**
 * Subida de un PDF directo al almacenamiento con su avance (FR-014, FR-038, R-87, Regla 4): calcula
 * la huella en el navegador, pide la URL prefirmada, hace el `PUT` con el progreso visible
 * (`role="progressbar"` con `aria-valuenow`) y anuncia el resultado. El archivo nunca pasa por el
 * servidor de la aplicación.
 */
export default function SubidaConProgreso({
    etiqueta,
    maximoBytes,
    restanteBytes,
    bloqueo = null,
    preparar,
    confirmar,
    alTerminar,
}: Props) {
    const id = useId();
    const entrada = useRef<HTMLInputElement>(null);
    const subida = useRef<SubidaDirecta | null>(null);
    const [archivo, setArchivo] = useState<File | null>(null);
    const [avance, setAvance] = useState<number | null>(null);
    const [preparando, setPreparando] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [anuncio, setAnuncio] = useState('');
    const ocupada = preparando || avance !== null;

    async function enviar(evento: FormEvent) {
        evento.preventDefault();
        setError(null);
        setAnuncio('');

        if (archivo === null) {
            setError('Elige el archivo PDF.');

            return;
        }

        if (
            archivo.type !== 'application/pdf' &&
            !archivo.name.toLowerCase().endsWith('.pdf')
        ) {
            setError('El archivo debe ser un PDF.');

            return;
        }

        if (archivo.size > maximoBytes) {
            setError(
                `El archivo supera el tamaño máximo de ${tamanoLegible(maximoBytes)}.`,
            );

            return;
        }

        if (archivo.size > restanteBytes) {
            setError(
                `Tu expediente solo tiene ${tamanoLegible(restanteBytes)} libres.`,
            );

            return;
        }

        setPreparando(true);
        let destino: DestinoConId | string;

        try {
            destino = await preparar(archivo, await huellaDeArchivo(archivo));
        } catch (excepcion) {
            setError(
                excepcion instanceof HuellaNoDisponible
                    ? excepcion.message
                    : 'No se pudo preparar la subida. Recarga la página e inténtalo de nuevo.',
            );

            return;
        } finally {
            setPreparando(false);
        }

        if (typeof destino === 'string') {
            setError(destino);

            return;
        }

        try {
            setAvance(0);
            subida.current = subirDirecto(archivo, destino, {
                alAvanzar: setAvance,
            });
            await subida.current.promesa;
        } catch (excepcion) {
            setAvance(null);
            setError(
                excepcion instanceof ErrorDeSubida
                    ? excepcion.message
                    : 'No se pudo subir el archivo. Inténtalo de nuevo.',
            );

            return;
        } finally {
            subida.current = null;
        }

        const errorDeConfirmacion = await confirmar(destino.id);
        setAvance(null);

        if (errorDeConfirmacion !== null) {
            setError(errorDeConfirmacion);

            return;
        }

        setAnuncio(`Se subió «${archivo.name}». Lo estamos verificando.`);
        setArchivo(null);

        if (entrada.current) {
            entrada.current.value = '';
        }

        alTerminar();
    }

    return (
        <form onSubmit={enviar} className="grid gap-2">
            <label htmlFor={id} className="text-etiqueta font-semibold">
                {etiqueta}
            </label>
            <input
                ref={entrada}
                id={id}
                type="file"
                accept="application/pdf,.pdf"
                disabled={ocupada || bloqueo !== null}
                onChange={(evento) =>
                    setArchivo(evento.target.files?.[0] ?? null)
                }
                aria-describedby={`${id}-ayuda${error ? ` ${id}-error` : ''}`}
                aria-invalid={error ? true : undefined}
                className="block w-full rounded-lg border border-input bg-background p-2 text-celda file:mr-3 file:rounded-md file:border-0 file:bg-secondary file:px-3 file:py-2 file:text-celda file:font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            />
            <p id={`${id}-ayuda`} className="text-ayuda text-muted-foreground">
                {bloqueo ??
                    `Solo PDF de hasta ${tamanoLegible(maximoBytes)}. Te quedan ${tamanoLegible(Math.max(0, restanteBytes))} en el expediente.`}
            </p>

            {avance !== null && (
                <div className="grid gap-1">
                    <div
                        role="progressbar"
                        aria-label={`Subiendo ${archivo?.name ?? 'el archivo'}`}
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={avance}
                        className="h-2 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            className="h-full bg-primary transition-[width]"
                            style={{ width: `${avance}%` }}
                        />
                    </div>
                    <p className="text-ayuda text-muted-foreground">
                        {avance} %
                    </p>
                </div>
            )}

            <InputError id={`${id}-error`} role="alert" message={error ?? ''} />

            <div className="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    variant="outline"
                    disabled={ocupada || bloqueo !== null}
                >
                    {ocupada && <Spinner />}
                    Subir PDF
                </Button>
                {avance !== null && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => subida.current?.cancelar()}
                    >
                        Cancelar
                    </Button>
                )}
            </div>

            <p className="sr-only" aria-live="polite">
                {anuncio}
            </p>
        </form>
    );
}
