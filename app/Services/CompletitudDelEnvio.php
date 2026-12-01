<?php

namespace App\Services;

use App\Enums\EstadoSustento;
use App\Enums\GrupoRequisito;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Requisito;
use App\Models\Sustento;
use Illuminate\Validation\ValidationException;

/**
 * Lo que el envío exige del borrador antes de la sentencia del plazo (FR-012, FR-015, FR-018 a
 * FR-020), con los mismos mensajes que «Revisión» en el asistente:
 *
 * - la identidad del postulante completa y un puesto de la convocatoria;
 * - una declaración en cada requisito del puesto;
 * - al menos un sustento subido o verificado en formación, experiencia general, experiencia
 *   específica y cursos (en conocimientos el sustento es opcional);
 * - ningún sustento vinculado subiendo (`pendiente`) ni rechazado. Uno `subido` cuya
 *   verificación todavía no termina no bloquea el envío (R-87).
 *
 * US3 y US7 agregan las aceptaciones y las bonificaciones.
 */
class CompletitudDelEnvio
{
    /** Estados de un sustento que cuentan para su requisito. */
    private const array ESTADOS_VALIDOS = [EstadoSustento::Subido, EstadoSustento::Verificado];

    /**
     * Mensajes de lo que falta, en el orden del asistente; vacío si está completo.
     *
     * @return list<string>
     */
    public function faltantes(Postulacion $postulacion, Postulante $postulante): array
    {
        $postulacion->loadMissing('puesto');
        $faltantes = [];

        if (blank($postulante->dni) || blank($postulante->nombres)) {
            $faltantes[] = 'Completa tu DNI y tus nombres en tu perfil.';
        }

        // La FK garantiza que el puesto existe; que sea de esta convocatoria lo comprueba aquí.
        if ($postulacion->puesto->convocatoria_id !== $postulacion->convocatoria_id) {
            return [...$faltantes, 'Elige un puesto de esta convocatoria.'];
        }

        $sustentos = $postulacion->sustentosVinculados()->get();

        foreach ($postulacion->puesto->requisitos()->orderBy('orden')->orderBy('id')->get() as $requisito) {
            $declaracion = (string) data_get($postulacion->borrador, "respuestas.{$requisito->id}.declaracion", '');

            if (trim($declaracion) === '') {
                $faltantes[] = "Escribe tu declaración para «{$requisito->descripcion}».";
            }

            if ($this->exigeSustento($requisito) && ! $sustentos->contains(fn (Sustento $sustento): bool => $sustento->requisito_id === $requisito->id && in_array($sustento->estado, self::ESTADOS_VALIDOS, true))) {
                $faltantes[] = "Adjunta al menos un sustento en PDF para «{$requisito->descripcion}».";
            }
        }

        foreach ($sustentos as $sustento) {
            $faltantes[] = match ($sustento->estado) {
                EstadoSustento::Rechazado => "Reemplaza o quita «{$sustento->nombre}»: fue rechazado.",
                EstadoSustento::Pendiente => "Espera a que termine de subir «{$sustento->nombre}».",
                default => null,
            };
        }

        return array_values(array_filter($faltantes));
    }

    /**
     * @throws ValidationException con lo que falta en `completitud`
     */
    public function validar(Postulacion $postulacion, Postulante $postulante): void
    {
        $faltantes = $this->faltantes($postulacion, $postulante);

        if ($faltantes !== []) {
            throw ValidationException::withMessages(['completitud' => $faltantes]);
        }
    }

    private function exigeSustento(Requisito $requisito): bool
    {
        return $requisito->grupo !== GrupoRequisito::Conocimientos;
    }
}
