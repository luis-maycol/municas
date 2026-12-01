<?php

namespace App\Services;

use App\Models\Postulacion;
use App\Models\Postulante;
use Illuminate\Validation\ValidationException;

/**
 * Lo que el envío exige del borrador antes de la sentencia del plazo (FR-012, FR-015, FR-018 a
 * FR-020). En US1: un puesto de la convocatoria y la identidad del postulante completa (el
 * contenido lleva también la razón social de la municipalidad). US2, US3 y US7 agregan los
 * requisitos y sus sustentos, las aceptaciones y las bonificaciones.
 */
class CompletitudDelEnvio
{
    /**
     * Mensajes de lo que falta, en el orden del asistente; vacío si está completo.
     *
     * @return list<string>
     */
    public function faltantes(Postulacion $postulacion, Postulante $postulante): array
    {
        $postulacion->loadMissing(['puesto', 'municipalidad']);
        $faltantes = [];

        if (blank($postulante->dni) || blank($postulante->nombres)) {
            $faltantes[] = 'Completa tu DNI y tus nombres en tu perfil.';
        }

        // La FK garantiza que el puesto existe; que sea de esta convocatoria lo comprueba aquí.
        if ($postulacion->puesto->convocatoria_id !== $postulacion->convocatoria_id) {
            $faltantes[] = 'Elige un puesto de esta convocatoria.';
        }

        return $faltantes;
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
}
