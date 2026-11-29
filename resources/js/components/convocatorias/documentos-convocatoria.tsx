import { router, useHttp } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import CampoFeDeErratas from '@/components/convocatorias/campo-fe-de-erratas';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import GrupoDeFormulario, {
    CLASE_DOS_COLUMNAS,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import InputError from '@/components/input-error';
import { Campo, CLASE_SELECT } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { ErrorDeSubida, subirDirecto } from '@/lib/subida-directa';
import type { SubidaDirecta } from '@/lib/subida-directa';
import { confirmar, destroy, show, store } from '@/routes/rrhh/documentos';
import type { DocumentoDelPanel } from '@/types/convocatorias';

type Props = {
    slug: string;
    convocatoriaId: number;
    documentos: DocumentoDelPanel[];
    maximoBytes: number;
    esBorrador: boolean;
    conFeDeErratas: boolean;
    motivoSoloLectura?: string;
};

type RespuestaDeSubida = {
    documento_id: number;
    url: string;
    headers: Record<string, string>;
    vence_en: string;
};

const TIPOS = [
    { valor: 'bases', etiqueta: 'Bases' },
    { valor: 'formato_declaracion', etiqueta: 'Formato de declaración jurada' },
];

/** Recarga parcial mientras algún documento está en verificación. */
const ESPERA_DE_VERIFICACION_MS = 2000;

function tamano(bytes: number | null): string {
    if (bytes === null) {
        return '';
    }

    return bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/**
 * Pestaña «Documentos» (FR-006, FR-015, R-67): las bases y los formatos se suben directo al
 * almacenamiento con la URL prefirmada; el PDF nunca pasa por el servidor de la aplicación.
 * Después de confirmar, la página consulta el estado con recargas parciales hasta que el
 * documento queda verificado o rechazado.
 */
export default function DocumentosConvocatoria({
    slug,
    convocatoriaId,
    documentos,
    maximoBytes,
    esBorrador,
    conFeDeErratas,
    motivoSoloLectura,
}: Props) {
    const argumentos = { municipalidad: slug, convocatoria: convocatoriaId };
    const http = useHttp<
        { tipo: string; nombre: string; tamano_bytes: number },
        RespuestaDeSubida
    >({ tipo: 'bases', nombre: '', tamano_bytes: 0 });
    const [archivo, setArchivo] = useState<File | null>(null);
    const [feDeErratas, setFeDeErratas] = useState('');
    const [avance, setAvance] = useState<number | null>(null);
    const [errorDeSubida, setErrorDeSubida] = useState<string | null>(null);
    const [errorDeArchivo, setErrorDeArchivo] = useState<string | null>(null);
    const [errorDeConfirmacion, setErrorDeConfirmacion] = useState<
        string | null
    >(null);
    const subida = useRef<SubidaDirecta | null>(null);
    const hayPendientes = documentos.some(
        (documento) => documento.estado === 'pendiente',
    );
    const megas = Math.floor(maximoBytes / 1048576);

    useEffect(() => {
        if (!hayPendientes) {
            return;
        }

        const espera = window.setTimeout(
            () =>
                router.reload({
                    only: ['documentos', 'faltantes_para_publicar'],
                }),
            ESPERA_DE_VERIFICACION_MS,
        );

        return () => window.clearTimeout(espera);
    }, [hayPendientes, documentos]);

    async function enviar(evento: FormEvent) {
        evento.preventDefault();
        setErrorDeSubida(null);
        setErrorDeArchivo(null);
        setErrorDeConfirmacion(null);

        if (archivo === null) {
            setErrorDeArchivo('Falta elegir el archivo PDF.');

            return;
        }

        if (archivo.size > maximoBytes) {
            setErrorDeArchivo(
                `El archivo supera el tamaño máximo de ${megas} MB.`,
            );

            return;
        }

        http.transform((datos) => ({ ...datos, tamano_bytes: archivo.size }));

        let destino: RespuestaDeSubida | undefined;

        try {
            // Con 422, useHttp deja los errores en `http.errors` y devuelve `undefined`.
            destino = await http.post(store.url(argumentos));
        } catch {
            setErrorDeSubida(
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
        } catch (error) {
            setAvance(null);
            setErrorDeSubida(
                error instanceof ErrorDeSubida
                    ? error.message
                    : 'No se pudo subir el archivo. Se puede reintentar.',
            );

            return;
        } finally {
            subida.current = null;
        }

        router.post(
            confirmar.url({ ...argumentos, documento: documentoId }),
            conFeDeErratas ? { fe_de_erratas: feDeErratas } : {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setAvance(null);
                    setArchivo(null);
                    setFeDeErratas('');
                    http.reset();
                },
                onError: (errores) => {
                    setAvance(null);
                    setErrorDeConfirmacion(
                        errores.fe_de_erratas ??
                            errores.version ??
                            errores.documento ??
                            Object.values(errores)[0] ??
                            null,
                    );
                },
            },
        );
    }

    const subiendo = avance !== null || http.processing;
    // La guarda de la convocatoria responde en `version`, que no es un campo del formulario.
    const erroresDeLaPeticion = http.errors as Record<
        string,
        string | undefined
    >;

    return (
        <div className="grid max-w-[880px] gap-6">
            {documentos.length === 0 ? (
                <div className="rounded-xl border border-border bg-card p-8">
                    <p className="text-cuerpo text-muted-foreground">
                        Aún no hay documentos. Para publicar se necesitan las
                        bases en PDF, ya verificadas.
                    </p>
                </div>
            ) : (
                <ul className="grid gap-3" aria-live="polite">
                    {documentos.map((documento) => (
                        <li
                            key={documento.id}
                            className="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <div className="flex min-w-0 items-start gap-3">
                                <FileText
                                    aria-hidden="true"
                                    className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                />
                                <div className="min-w-0">
                                    <p className="font-semibold break-words">
                                        {documento.nombre}
                                    </p>
                                    <p className="text-ayuda text-muted-foreground">
                                        {documento.tipo_etiqueta}
                                        {documento.tamano_bytes !== null &&
                                            ` · ${tamano(documento.tamano_bytes)}`}
                                        {!documento.vigente &&
                                            documento.estado === 'verificado' &&
                                            ' · Reemplazado'}
                                    </p>
                                    {documento.motivo_rechazo && (
                                        <p className="text-ayuda text-destructive">
                                            {documento.motivo_rechazo}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant={
                                        documento.estado === 'verificado'
                                            ? 'secondary'
                                            : 'outline'
                                    }
                                    className="h-6 rounded-full px-2.5"
                                >
                                    {documento.estado === 'pendiente' && (
                                        <Spinner aria-hidden="true" />
                                    )}
                                    {documento.estado_etiqueta}
                                </Badge>
                                {documento.estado !== 'rechazado' && (
                                    <Button variant="outline" size="sm" asChild>
                                        <a
                                            href={show.url({
                                                ...argumentos,
                                                documento: documento.id,
                                            })}
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            Ver
                                            <span className="sr-only">
                                                {' '}
                                                {documento.nombre} (se abre en
                                                otra pestaña)
                                            </span>
                                        </a>
                                    </Button>
                                )}
                                {(esBorrador ||
                                    documento.estado !== 'verificado') && (
                                    <DialogoDeAccion
                                        disparador={
                                            <>
                                                Quitar
                                                <span className="sr-only">
                                                    {' '}
                                                    {documento.nombre}
                                                </span>
                                            </>
                                        }
                                        titulo={`¿Quitar «${documento.nombre}»?`}
                                        descripcion="Se borran el documento y su archivo."
                                        accion={destroy.form({
                                            ...argumentos,
                                            documento: documento.id,
                                        })}
                                        etiquetaConfirmar="Quitar documento"
                                        peligro
                                        motivoDeshabilitado={motivoSoloLectura}
                                    />
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            {motivoSoloLectura === undefined && (
                <form onSubmit={enviar} noValidate className="grid gap-6">
                    <GrupoDeFormulario
                        titulo="Subir un documento"
                        descripcion={`PDF de hasta ${megas} MB. Unas bases nuevas reemplazan a las vigentes cuando se verifican; las anteriores se conservan.`}
                    >
                        <div className={CLASE_DOS_COLUMNAS}>
                            <Campo
                                id="documento-tipo"
                                etiqueta="Tipo"
                                error={http.errors.tipo}
                            >
                                {(describedBy) => (
                                    <select
                                        id="documento-tipo"
                                        value={http.data.tipo}
                                        onChange={(e) =>
                                            http.setData('tipo', e.target.value)
                                        }
                                        className={CLASE_SELECT}
                                        aria-describedby={describedBy}
                                    >
                                        {TIPOS.map((tipo) => (
                                            <option
                                                key={tipo.valor}
                                                value={tipo.valor}
                                            >
                                                {tipo.etiqueta}
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </Campo>
                            <Campo
                                id="documento-nombre"
                                etiqueta="Nombre visible"
                                ayuda="Así se verá y se descargará. Máximo 150 caracteres."
                                error={http.errors.nombre}
                            >
                                {(describedBy) => (
                                    <Input
                                        id="documento-nombre"
                                        value={http.data.nombre}
                                        onChange={(e) =>
                                            http.setData(
                                                'nombre',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={150}
                                        required
                                        aria-invalid={
                                            http.errors.nombre
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="documento-archivo">
                                Archivo PDF
                            </Label>
                            <input
                                id="documento-archivo"
                                type="file"
                                accept="application/pdf,.pdf"
                                onChange={(e) =>
                                    setArchivo(e.target.files?.[0] ?? null)
                                }
                                aria-invalid={
                                    errorDeArchivo || http.errors.tamano_bytes
                                        ? true
                                        : undefined
                                }
                                aria-describedby="documento-archivo-error"
                                className="text-cuerpo file:mr-3 file:rounded-lg file:border file:border-input file:bg-background file:px-3 file:py-2 file:text-etiqueta file:font-semibold"
                            />
                            <InputError
                                id="documento-archivo-error"
                                role="alert"
                                message={
                                    errorDeArchivo ?? http.errors.tamano_bytes
                                }
                            />
                        </div>

                        {conFeDeErratas && (
                            <CampoFeDeErratas
                                valor={feDeErratas}
                                alCambiar={setFeDeErratas}
                            />
                        )}

                        {avance !== null && (
                            <div className="grid gap-2">
                                <label
                                    htmlFor="documento-avance"
                                    className="text-etiqueta font-semibold"
                                >
                                    Avance de la subida: {avance} %
                                </label>
                                <progress
                                    id="documento-avance"
                                    value={avance}
                                    max={100}
                                    className="h-2 w-full accent-primary"
                                />
                            </div>
                        )}

                        {(errorDeSubida ??
                            errorDeConfirmacion ??
                            erroresDeLaPeticion.version) && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    <p role="alert">
                                        {errorDeSubida ??
                                            errorDeConfirmacion ??
                                            erroresDeLaPeticion.version}
                                    </p>
                                </AlertDescription>
                            </Alert>
                        )}
                    </GrupoDeFormulario>

                    <PieDeFormulario>
                        {avance !== null && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => subida.current?.cancelar()}
                            >
                                Cancelar subida
                            </Button>
                        )}
                        <Button type="submit" disabled={subiendo}>
                            {subiendo && <Spinner />}
                            {errorDeSubida
                                ? 'Reintentar subida'
                                : 'Subir documento'}
                        </Button>
                    </PieDeFormulario>
                </form>
            )}
        </div>
    );
}
