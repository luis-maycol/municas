import { Form } from '@inertiajs/react';
import CampoFeDeErratas from '@/components/convocatorias/campo-fe-de-erratas';
import GrupoDeFormulario, {
    CLASE_DOS_COLUMNAS,
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import { Campo } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/rrhh/cronograma';
import type { CronogramaDelFormulario } from '@/types/convocatorias';

export type CampoDeEtapa = {
    nombre: string;
    etiqueta: string;
    esFin?: boolean;
};

export type Etapa = { titulo: string; campos: CampoDeEtapa[] };

/** Las ocho etapas de FR-007, en orden. */
export const ETAPAS: Etapa[] = [
    {
        titulo: 'Difusión en Talento Perú',
        campos: [
            { nombre: 'difusion_inicio_en', etiqueta: 'Inicio' },
            { nombre: 'difusion_fin_en', etiqueta: 'Fin', esFin: true },
        ],
    },
    {
        titulo: 'Postulación',
        campos: [
            { nombre: 'postulacion_inicio_en', etiqueta: 'Inicio' },
            {
                nombre: 'postulacion_cierre_en',
                etiqueta: 'Cierre',
                esFin: true,
            },
        ],
    },
    {
        titulo: 'Evaluación curricular',
        campos: [
            { nombre: 'curricular_inicio_en', etiqueta: 'Inicio' },
            { nombre: 'curricular_fin_en', etiqueta: 'Fin', esFin: true },
        ],
    },
    {
        titulo: 'Publicación de resultados curriculares',
        campos: [
            { nombre: 'resultados_curriculares_en', etiqueta: 'Fecha y hora' },
        ],
    },
    {
        titulo: 'Presentación de reclamos',
        campos: [
            { nombre: 'reclamos_inicio_en', etiqueta: 'Inicio' },
            { nombre: 'reclamos_fin_en', etiqueta: 'Fin', esFin: true },
        ],
    },
    {
        titulo: 'Absolución de reclamos',
        campos: [
            { nombre: 'absolucion_inicio_en', etiqueta: 'Inicio' },
            { nombre: 'absolucion_fin_en', etiqueta: 'Fin', esFin: true },
        ],
    },
    {
        titulo: 'Entrevista personal',
        campos: [
            { nombre: 'entrevista_inicio_en', etiqueta: 'Inicio' },
            { nombre: 'entrevista_fin_en', etiqueta: 'Fin', esFin: true },
        ],
    },
    {
        titulo: 'Publicación de resultados finales',
        campos: [{ nombre: 'resultados_finales_en', etiqueta: 'Fecha y hora' }],
    },
];

/**
 * «hasta las HH:MM:59» del último minuto incluido (R-63). El valor del campo ya está en hora de
 * Lima, así que basta leer su hora.
 */
export function lecturaDelFin(valor: string | null): string | null {
    const hora = valor?.split('T')[1];

    return hora ? `Acepta hasta las ${hora}:59 de ese día.` : null;
}

type Props = {
    slug: string;
    convocatoriaId: number;
    version: number;
    cronograma: CronogramaDelFormulario;
    conFeDeErratas: boolean;
    motivoSoloLectura?: string;
};

/**
 * Pestaña «Cronograma» (FR-007, FR-008, FR-010): fechas y horas de Lima con etiqueta visible y un
 * error por etapa. En cada fin de plazo va el último minuto incluido.
 */
export default function FormularioCronograma({
    slug,
    convocatoriaId,
    version,
    cronograma,
    conFeDeErratas,
    motivoSoloLectura,
}: Props) {
    return (
        <Form
            {...update.form({
                municipalidad: slug,
                convocatoria: convocatoriaId,
            })}
            options={{ preserveScroll: true, preserveState: true }}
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
                            Todas las fechas y horas son de Lima (UTC−5). En
                            cada fin de plazo va el último minuto incluido:
                            23:59 acepta postulaciones hasta las 23:59:59.
                        </p>

                        {errors.version && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    <p role="alert">{errors.version}</p>
                                </AlertDescription>
                            </Alert>
                        )}

                        {ETAPAS.map((etapa) => (
                            <GrupoDeFormulario
                                key={etapa.titulo}
                                titulo={etapa.titulo}
                            >
                                <div className={CLASE_DOS_COLUMNAS}>
                                    {etapa.campos.map((campo) => (
                                        <Campo
                                            key={campo.nombre}
                                            id={campo.nombre}
                                            etiqueta={`${campo.etiqueta} (hora de Lima)`}
                                            ayuda={
                                                campo.esFin
                                                    ? (lecturaDelFin(
                                                          cronograma[
                                                              campo.nombre
                                                          ],
                                                      ) ??
                                                      'Último minuto incluido: 23:59 acepta hasta las 23:59:59.')
                                                    : undefined
                                            }
                                            error={errors[campo.nombre]}
                                        >
                                            {(describedBy) => (
                                                <Input
                                                    id={campo.nombre}
                                                    name={campo.nombre}
                                                    type="datetime-local"
                                                    defaultValue={
                                                        cronograma[
                                                            campo.nombre
                                                        ] ?? ''
                                                    }
                                                    aria-invalid={
                                                        errors[campo.nombre]
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        describedBy
                                                    }
                                                />
                                            )}
                                        </Campo>
                                    ))}
                                </div>
                            </GrupoDeFormulario>
                        ))}

                        {conFeDeErratas && (
                            <CampoFeDeErratas error={errors.fe_de_erratas} />
                        )}

                        {motivoSoloLectura === undefined && (
                            <PieDeFormulario>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar cronograma
                                </Button>
                            </PieDeFormulario>
                        )}
                    </fieldset>
                );
            }}
        </Form>
    );
}
