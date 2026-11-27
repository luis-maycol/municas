import { Form } from '@inertiajs/react';
import type { ChangeEvent } from 'react';
import { useState } from 'react';
import CampoFeDeErratas from '@/components/convocatorias/campo-fe-de-erratas';
import GrupoDeFormulario, {
    CLASE_CAMPO_EN_SUBGRID,
    CLASE_FORMULARIO_DEL_PANEL,
    CLASE_TRES_COLUMNAS,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/rrhh/evaluacion';
import type {
    EtapaDeEvaluacion,
    TipoEtapaEvaluacion,
} from '@/types/convocatorias';

const ETAPAS: { tipo: TipoEtapaEvaluacion; titulo: string }[] = [
    { tipo: 'curricular', titulo: 'Evaluación curricular' },
    { tipo: 'entrevista', titulo: 'Entrevista personal' },
];

type Props = {
    slug: string;
    convocatoriaId: number;
    version: number;
    evaluacion: Record<TipoEtapaEvaluacion, EtapaDeEvaluacion | null>;
    conFeDeErratas: boolean;
    motivoSoloLectura?: string;
};

/**
 * Pestaña «Evaluación» (FR-011): peso y puntajes por etapa evaluable, con la suma de pesos a la
 * vista. El servidor vuelve a comprobar que sumen 100.
 */
export default function FormularioEvaluacion({
    slug,
    convocatoriaId,
    version,
    evaluacion,
    conFeDeErratas,
    motivoSoloLectura,
}: Props) {
    const [pesos, setPesos] = useState<Record<TipoEtapaEvaluacion, string>>({
        curricular: String(evaluacion.curricular?.peso_porcentaje ?? 50),
        entrevista: String(evaluacion.entrevista?.peso_porcentaje ?? 50),
    });
    const suma = ETAPAS.reduce(
        (total, etapa) => total + (Number.parseInt(pesos[etapa.tipo], 10) || 0),
        0,
    );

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

                        {(errors.version ?? errors.etapas) && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    <p role="alert">
                                        {errors.version ?? errors.etapas}
                                    </p>
                                </AlertDescription>
                            </Alert>
                        )}

                        {ETAPAS.map(({ tipo, titulo }) => {
                            const etapa = evaluacion[tipo];
                            const campos = [
                                {
                                    nombre: 'peso_porcentaje',
                                    etiqueta: 'Peso (%)',
                                    ayuda: 'Entero de 0 a 100.',
                                },
                                {
                                    nombre: 'puntaje_maximo',
                                    etiqueta: 'Puntaje máximo',
                                    ayuda: 'Mayor que 0, hasta 2 decimales.',
                                },
                                {
                                    nombre: 'puntaje_minimo',
                                    etiqueta: 'Puntaje mínimo aprobatorio',
                                    ayuda: 'Entre 0 y el máximo.',
                                },
                            ];

                            return (
                                <GrupoDeFormulario key={tipo} titulo={titulo}>
                                    <div className={CLASE_TRES_COLUMNAS}>
                                        {campos.map((campo) => {
                                            const id = `${tipo}-${campo.nombre}`;
                                            const clave = `etapas.${tipo}.${campo.nombre}`;
                                            const error = errors[clave];
                                            const esPeso =
                                                campo.nombre ===
                                                'peso_porcentaje';

                                            return (
                                                <div
                                                    key={campo.nombre}
                                                    className={
                                                        CLASE_CAMPO_EN_SUBGRID
                                                    }
                                                >
                                                    <Label htmlFor={id}>
                                                        {campo.etiqueta}
                                                    </Label>
                                                    <Input
                                                        id={id}
                                                        name={`etapas[${tipo}][${campo.nombre}]`}
                                                        inputMode={
                                                            esPeso
                                                                ? 'numeric'
                                                                : 'decimal'
                                                        }
                                                        {...(esPeso
                                                            ? {
                                                                  value: pesos[
                                                                      tipo
                                                                  ],
                                                                  onChange: (
                                                                      evento: ChangeEvent<HTMLInputElement>,
                                                                  ) =>
                                                                      setPesos({
                                                                          ...pesos,
                                                                          [tipo]: evento
                                                                              .target
                                                                              .value,
                                                                      }),
                                                              }
                                                            : {
                                                                  defaultValue:
                                                                      campo.nombre ===
                                                                      'puntaje_maximo'
                                                                          ? (etapa?.puntaje_maximo ??
                                                                            '100')
                                                                          : (etapa?.puntaje_minimo ??
                                                                            ''),
                                                              })}
                                                        required
                                                        aria-invalid={
                                                            error
                                                                ? true
                                                                : undefined
                                                        }
                                                        aria-describedby={`${id}-ayuda${error ? ` ${id}-error` : ''}`}
                                                    />
                                                    <p
                                                        id={`${id}-ayuda`}
                                                        className="text-ayuda text-muted-foreground"
                                                    >
                                                        {campo.ayuda}
                                                    </p>
                                                    <InputError
                                                        id={`${id}-error`}
                                                        role="alert"
                                                        message={error}
                                                    />
                                                </div>
                                            );
                                        })}
                                    </div>
                                </GrupoDeFormulario>
                            );
                        })}

                        <p
                            className={
                                suma === 100
                                    ? 'text-etiqueta font-semibold'
                                    : 'text-etiqueta font-semibold text-destructive'
                            }
                            aria-live="polite"
                        >
                            Suma de pesos: {suma} %{' '}
                            {suma === 100 ? '(correcta)' : '(debe ser 100 %)'}
                        </p>

                        {conFeDeErratas && (
                            <CampoFeDeErratas error={errors.fe_de_erratas} />
                        )}

                        {motivoSoloLectura === undefined && (
                            <PieDeFormulario>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar evaluación
                                </Button>
                            </PieDeFormulario>
                        )}
                    </fieldset>
                );
            }}
        </Form>
    );
}
