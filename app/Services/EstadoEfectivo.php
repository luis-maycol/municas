<?php

namespace App\Services;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use Carbon\CarbonImmutable;

/**
 * Estado que se muestra de una convocatoria (R-64, FR-018a): adelanta el estado guardado según
 * el cronograma y la hora de la BD que recibe, para que nadie vea abierta una convocatoria
 * cerrada aunque el comando de transiciones vaya atrasado. Es pura y sin consultas.
 *
 * Solo sirve para mostrar: toda decisión de estado se toma en la BD con la guarda condicional
 * de R-66 y `RelojDeBaseDeDatos::expresionAhora()`.
 *
 * @phpstan-type DatosDeEstado array{estado: EstadoConvocatoria, postulacion_inicio_en: ?CarbonImmutable, postulacion_cierre_en: ?CarbonImmutable, curricular_inicio_en: ?CarbonImmutable}
 */
final class EstadoEfectivo
{
    public const string EDICION_LIBRE = 'libre';

    public const string EDICION_CON_FE_DE_ERRATAS = 'con_fe_de_erratas';

    public const string EDICION_SOLO_POSTERIORES = 'solo_posteriores';

    public const string EDICION_NINGUNA = 'ninguna';

    /**
     * `publicada` → `en_postulacion` desde el inicio; → `cerrada` desde el cierre (intervalo
     * semiabierto [inicio, cierre)); `cerrada` → `en_evaluacion` desde el inicio curricular.
     * `borrador`, `en_evaluacion` y los estados finales no se adelantan.
     *
     * @param  Convocatoria|DatosDeEstado  $datos
     */
    public static function de(Convocatoria|array $datos, CarbonImmutable $ahora): EstadoConvocatoria
    {
        $datos = self::datos($datos);
        $estado = $datos['estado'];

        if ($estado === EstadoConvocatoria::Publicada && self::llego($datos['postulacion_inicio_en'], $ahora)) {
            $estado = EstadoConvocatoria::EnPostulacion;
        }

        if ($estado === EstadoConvocatoria::EnPostulacion && self::llego($datos['postulacion_cierre_en'], $ahora)) {
            $estado = EstadoConvocatoria::Cerrada;
        }

        // Los pasos se encadenan como en el comando de transiciones (R-65): una publicada con
        // todo vencido se muestra como la dejaría una sola corrida.
        if ($estado === EstadoConvocatoria::Cerrada && self::llego($datos['curricular_inicio_en'], $ahora)) {
            $estado = EstadoConvocatoria::EnEvaluacion;
        }

        return $estado;
    }

    /**
     * Qué puede editar RRHH, para la interfaz (FR-006, FR-006a); nunca reemplaza la guarda en la
     * BD. Borrador: todo; publicada antes del inicio: todo con fe de erratas; desde el inicio y
     * hasta la evaluación: solo las etapas posteriores al cierre; estados finales: nada.
     *
     * @param  Convocatoria|DatosDeEstado  $datos
     * @return self::EDICION_*
     */
    public static function edicionPermitida(Convocatoria|array $datos, CarbonImmutable $ahora): string
    {
        $estado = self::de($datos, $ahora);

        return match (true) {
            $estado === EstadoConvocatoria::Borrador => self::EDICION_LIBRE,
            $estado === EstadoConvocatoria::Publicada => self::EDICION_CON_FE_DE_ERRATAS,
            $estado->esFinal() => self::EDICION_NINGUNA,
            default => self::EDICION_SOLO_POSTERIORES,
        };
    }

    /**
     * @param  Convocatoria|DatosDeEstado  $datos
     * @return DatosDeEstado
     */
    private static function datos(Convocatoria|array $datos): array
    {
        if (is_array($datos)) {
            return $datos;
        }

        return [
            'estado' => $datos->estado,
            'postulacion_inicio_en' => $datos->postulacion_inicio_en,
            'postulacion_cierre_en' => $datos->postulacion_cierre_en,
            'curricular_inicio_en' => $datos->curricular_inicio_en,
        ];
    }

    private static function llego(?CarbonImmutable $instante, CarbonImmutable $ahora): bool
    {
        return $instante !== null && $ahora->greaterThanOrEqualTo($instante);
    }
}
