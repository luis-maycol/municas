import { Form } from '@inertiajs/react';
import CamposDeEtapasPosteriores from '@/components/convocatorias/campos-de-etapas-posteriores';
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
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/rrhh/prorrogas';
import type {
    CronogramaDelFormulario,
    DocumentoDelPanel,
} from '@/types/convocatorias';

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
                    <SubidaDeDocumentoPublico
                        slug={slug}
                        convocatoriaId={convocatoriaId}
                        tipo="sustento_prorroga"
                        titulo="Subir un sustento"
                        ayudaDelNombre="Por ejemplo, «Resolución de prórroga». Se publica con el comunicado."
                        maximoBytes={maximoBytes}
                        hayPendientes={hayPendientes}
                    />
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
