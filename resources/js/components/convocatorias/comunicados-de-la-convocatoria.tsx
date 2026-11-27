import { Form } from '@inertiajs/react';
import SubidaDeDocumentoPublico from '@/components/convocatorias/subida-de-documento-publico';
import GrupoDeFormulario, {
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import {
    CLASE_AREA_DE_TEXTO,
    CLASE_SELECT,
    Campo,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatearFechaHora } from '@/lib/fecha';
import { store } from '@/routes/rrhh/comunicados';
import type {
    ComunicadoDelPanel,
    DocumentoDelPanel,
} from '@/types/convocatorias';

/**
 * Pestaña «Comunicados» (FR-025, FR-026): la lista por fecha con su tipo, y el formulario para
 * publicar un comunicado o una fe de erratas con un PDF opcional. Lo publicado no se edita ni se
 * borra: para corregirlo se publica otro. Los de prórroga, cancelación y cambio de cronograma
 * los publica el sistema.
 */
export default function ComunicadosDeLaConvocatoria({
    slug,
    convocatoriaId,
    comunicados,
    documentos,
    maximoBytes,
    motivoSoloLectura,
}: {
    slug: string;
    convocatoriaId: number;
    comunicados: ComunicadoDelPanel[];
    documentos: DocumentoDelPanel[];
    maximoBytes: number;
    motivoSoloLectura?: string;
}) {
    const adjuntos = documentos.filter(
        (documento) => documento.tipo === 'adjunto_comunicado',
    );
    const verificados = adjuntos.filter((documento) => documento.vigente);
    const hayPendientes = adjuntos.some(
        (documento) => documento.estado === 'pendiente',
    );

    return (
        <div className={CLASE_FORMULARIO_DEL_PANEL}>
            {comunicados.length === 0 ? (
                <div className="rounded-xl border border-border bg-card p-8">
                    <p className="text-cuerpo text-muted-foreground">
                        Aún no hay comunicados. Lo que se publique aquí aparece
                        en el detalle público y no se puede editar ni borrar.
                    </p>
                </div>
            ) : (
                <ol className="grid gap-3">
                    {comunicados.map((comunicado) => (
                        <li
                            key={comunicado.id}
                            className="grid gap-2 rounded-xl border border-border bg-card p-4"
                        >
                            <p className="flex flex-wrap items-center gap-2 text-ayuda text-muted-foreground">
                                <Badge
                                    variant="secondary"
                                    className="h-6 rounded-full px-2.5"
                                >
                                    {comunicado.tipo_etiqueta}
                                </Badge>
                                <time dateTime={comunicado.publicado_en}>
                                    {formatearFechaHora(
                                        comunicado.publicado_en,
                                    )}
                                </time>
                            </p>
                            <p className="font-semibold">{comunicado.titulo}</p>
                            <p className="text-cuerpo whitespace-pre-line">
                                {comunicado.texto}
                            </p>
                            {comunicado.documento && (
                                <p className="text-ayuda text-muted-foreground">
                                    PDF adjunto: {comunicado.documento.nombre}
                                </p>
                            )}
                        </li>
                    ))}
                </ol>
            )}

            {motivoSoloLectura === undefined && (
                <>
                    <SubidaDeDocumentoPublico
                        slug={slug}
                        convocatoriaId={convocatoriaId}
                        tipo="adjunto_comunicado"
                        titulo="PDF adjunto (opcional): se sube antes de publicar el comunicado"
                        ayudaDelNombre="Así se verá y se descargará en el portal. Máximo 150 caracteres."
                        maximoBytes={maximoBytes}
                        hayPendientes={hayPendientes}
                    />

                    <Form
                        {...store.form({
                            municipalidad: slug,
                            convocatoria: convocatoriaId,
                        })}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="grid gap-6"
                    >
                        {({ processing, errors: erroresDelServidor }) => {
                            const errors: Record<string, string | undefined> =
                                erroresDelServidor;

                            return (
                                <GrupoDeFormulario
                                    titulo="Publicar un comunicado"
                                    descripcion="Se publica al guardarlo, con la fecha y hora de Lima. No se puede editar ni borrar."
                                >
                                    {errors.version && (
                                        <Alert variant="destructive">
                                            <AlertDescription>
                                                <p role="alert">
                                                    {errors.version}
                                                </p>
                                            </AlertDescription>
                                        </Alert>
                                    )}
                                    <Campo
                                        id="comunicado-tipo"
                                        etiqueta="Tipo"
                                        error={errors.tipo}
                                    >
                                        {(describedBy) => (
                                            <select
                                                id="comunicado-tipo"
                                                name="tipo"
                                                defaultValue="comunicado"
                                                className={CLASE_SELECT}
                                                aria-describedby={describedBy}
                                            >
                                                <option value="comunicado">
                                                    Comunicado
                                                </option>
                                                <option value="fe_de_erratas">
                                                    Fe de erratas
                                                </option>
                                            </select>
                                        )}
                                    </Campo>
                                    <Campo
                                        id="comunicado-titulo"
                                        etiqueta="Título"
                                        ayuda="Máximo 150 caracteres."
                                        error={errors.titulo}
                                    >
                                        {(describedBy) => (
                                            <Input
                                                id="comunicado-titulo"
                                                name="titulo"
                                                maxLength={150}
                                                required
                                                aria-invalid={
                                                    errors.titulo
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={describedBy}
                                            />
                                        )}
                                    </Campo>
                                    <Campo
                                        id="comunicado-texto"
                                        etiqueta="Texto"
                                        ayuda="Se muestra como texto plano. Máximo 5 000 caracteres."
                                        error={errors.texto}
                                    >
                                        {(describedBy) => (
                                            <textarea
                                                id="comunicado-texto"
                                                name="texto"
                                                rows={5}
                                                maxLength={5000}
                                                required
                                                className={CLASE_AREA_DE_TEXTO}
                                                aria-invalid={
                                                    errors.texto
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={describedBy}
                                            />
                                        )}
                                    </Campo>
                                    <Campo
                                        id="comunicado-documento"
                                        etiqueta="PDF adjunto"
                                        error={errors.documento_id}
                                    >
                                        {(describedBy) => (
                                            <select
                                                id="comunicado-documento"
                                                name="documento_id"
                                                defaultValue=""
                                                className={CLASE_SELECT}
                                                aria-describedby={describedBy}
                                            >
                                                <option value="">
                                                    Sin PDF adjunto
                                                </option>
                                                {verificados.map(
                                                    (documento) => (
                                                        <option
                                                            key={documento.id}
                                                            value={documento.id}
                                                        >
                                                            {documento.nombre}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        )}
                                    </Campo>
                                    <PieDeFormulario>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Publicar comunicado
                                        </Button>
                                    </PieDeFormulario>
                                </GrupoDeFormulario>
                            );
                        }}
                    </Form>
                </>
            )}
        </div>
    );
}
