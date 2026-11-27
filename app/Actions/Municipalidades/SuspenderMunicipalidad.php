<?php

namespace App\Actions\Municipalidades;

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoMunicipalidad;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suspende una municipalidad activa: su personal pasa a solo lectura desde su siguiente
 * petición (FR-003, FR-004, R-06). Es reversible y no toca ningún cronograma (FR-004b). La
 * transición se decide sobre la fila bloqueada en el Primary, nunca sobre una convocatoria. En
 * la misma transacción marca `afectada_por_suspension` en las convocatorias con la postulación
 * en curso, para que RRHH pueda reabrirlas con una prórroga (FR-024 de la 004).
 */
class SuspenderMunicipalidad
{
    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * @throws ValidationException si la municipalidad no está activa
     */
    public function ejecutar(Municipalidad $municipalidad): Municipalidad
    {
        return DB::transaction(function () use ($municipalidad): Municipalidad {
            $municipalidad = Municipalidad::query()->lockForUpdate()->findOrFail($municipalidad->id);

            if (! $municipalidad->estaActiva()) {
                throw ValidationException::withMessages([
                    'estado' => "Solo se puede suspender una municipalidad activa; esta está «{$municipalidad->estado->etiqueta()}».",
                ]);
            }

            $municipalidad->forceFill([
                'estado' => EstadoMunicipalidad::Suspendida,
                'suspendida_en' => $this->reloj->ahora(),
            ])->save();

            // Reapertura (FR-024, R-74): las convocatorias con la postulación en curso según la
            // hora de la BD quedan marcadas; la marca no se quita al reactivar.
            Convocatoria::query()
                ->where('tenant_id', $municipalidad->id)
                ->whereIn('estado', [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion])
                ->where('postulacion_inicio_en', '<=', $this->reloj->expresionAhora())
                ->where('postulacion_cierre_en', '>', $this->reloj->expresionAhora())
                ->update(['afectada_por_suspension' => true]);

            $this->auditor->registrar('municipalidad.suspendida', $municipalidad);

            // El portal muestra el estado de la municipalidad (FR-034).
            $this->catalogo->invalidarMunicipalidad($municipalidad);

            return $municipalidad;
        });
    }
}
