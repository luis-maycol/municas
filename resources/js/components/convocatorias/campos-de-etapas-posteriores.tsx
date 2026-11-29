import CampoFechaHora from '@/components/convocatorias/campo-fecha-hora';
import {
    ETAPAS,
    lecturaDelFin,
} from '@/components/convocatorias/formulario-cronograma';
import GrupoDeFormulario, {
    CLASE_DOS_COLUMNAS,
} from '@/components/grupo-de-formulario';
import { Campo } from '@/components/municipalidad-formulario';
import type { CronogramaDelFormulario } from '@/types/convocatorias';

/** Etapas desde la evaluación curricular: las que cambian tras el inicio (FR-006a, FR-023). */
const POSTERIORES = ETAPAS.slice(2);

/**
 * Campos de las etapas posteriores al cierre en hora de Lima, con los valores guardados: los
 * usan la prórroga y el cambio de etapas posteriores. Los fines van con el último minuto
 * incluido (R-63).
 */
export default function CamposDeEtapasPosteriores({
    cronograma,
    errores,
    prefijo,
}: {
    cronograma: CronogramaDelFormulario;
    errores: Record<string, string | undefined>;
    prefijo: string;
}) {
    return POSTERIORES.map((etapa) => (
        <GrupoDeFormulario key={etapa.titulo} titulo={etapa.titulo}>
            <div className={CLASE_DOS_COLUMNAS}>
                {etapa.campos.map((campo) => {
                    const id = `${prefijo}-${campo.nombre}`;

                    return (
                        <Campo
                            key={campo.nombre}
                            id={id}
                            etiqueta={`${campo.etiqueta} (hora de Lima)`}
                            ayuda={
                                campo.esFin
                                    ? (lecturaDelFin(
                                          cronograma[campo.nombre],
                                      ) ??
                                      'Último minuto incluido: 23:59 acepta hasta las 23:59:59.')
                                    : undefined
                            }
                            error={errores[campo.nombre]}
                        >
                            {(describedBy) => (
                                <CampoFechaHora
                                    id={id}
                                    name={campo.nombre}
                                    valor={cronograma[campo.nombre]}
                                    etiqueta={`${etapa.titulo}, ${campo.etiqueta}`}
                                    esFin={campo.esFin}
                                    invalido={
                                        errores[campo.nombre] !== undefined
                                    }
                                    describedBy={describedBy}
                                />
                            )}
                        </Campo>
                    );
                })}
            </div>
        </GrupoDeFormulario>
    ));
}
