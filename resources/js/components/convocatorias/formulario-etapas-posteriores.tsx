import { Form } from '@inertiajs/react';
import CamposDeEtapasPosteriores from '@/components/convocatorias/campos-de-etapas-posteriores';
import GrupoDeFormulario, {
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import {
    CLASE_AREA_DE_TEXTO,
    Campo,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { posteriores } from '@/routes/rrhh/cronograma';
import type { CronogramaDelFormulario } from '@/types/convocatorias';

/**
 * «Cambiar etapas posteriores» (FR-006a, R-73): desde el inicio de la postulación solo cambian
 * las fechas desde la evaluación curricular, nunca el inicio ni el cierre, y cada cambio
 * publica un comunicado de cambio de cronograma con el texto que se escribe aquí.
 */
export default function FormularioEtapasPosteriores({
    slug,
    convocatoriaId,
    version,
    cronograma,
    motivoSoloLectura,
}: {
    slug: string;
    convocatoriaId: number;
    version: number;
    cronograma: CronogramaDelFormulario;
    motivoSoloLectura?: string;
}) {
    return (
        <Form
            {...posteriores.form({
                municipalidad: slug,
                convocatoria: convocatoriaId,
            })}
            options={{ preserveScroll: true }}
            className={CLASE_FORMULARIO_DEL_PANEL}
        >
            {({ processing, errors: erroresDelServidor }) => {
                const errors: Record<string, string | undefined> =
                    erroresDelServidor;

                return (
                    <fieldset
                        disabled={motivoSoloLectura !== undefined}
                        className="grid min-w-0 gap-6"
                    >
                        <input type="hidden" name="version" value={version} />
                        <p className="text-ayuda text-muted-foreground">
                            La postulación ya empezó: su inicio y su cierre no
                            cambian aquí (el cierre solo se mueve con una
                            prórroga). Todas las fechas son de Lima.
                        </p>

                        {errors.version && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    <p role="alert">{errors.version}</p>
                                </AlertDescription>
                            </Alert>
                        )}

                        <CamposDeEtapasPosteriores
                            cronograma={cronograma}
                            errores={errors}
                            prefijo="posteriores"
                        />

                        <GrupoDeFormulario titulo="Comunicado">
                            <Campo
                                id="posteriores-comunicado"
                                etiqueta="Texto del comunicado"
                                ayuda="Se publica en el detalle público con el cambio. Máximo 5 000 caracteres."
                                error={errors.texto_comunicado}
                            >
                                {(describedBy) => (
                                    <textarea
                                        id="posteriores-comunicado"
                                        name="texto_comunicado"
                                        rows={4}
                                        maxLength={5000}
                                        required
                                        className={CLASE_AREA_DE_TEXTO}
                                        aria-invalid={
                                            errors.texto_comunicado
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>
                        </GrupoDeFormulario>

                        {motivoSoloLectura === undefined && (
                            <PieDeFormulario>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Cambiar etapas posteriores
                                </Button>
                            </PieDeFormulario>
                        )}
                    </fieldset>
                );
            }}
        </Form>
    );
}
