<?php

namespace App\Actions\Municipalidades;

use App\Enums\EstadoMunicipalidad;
use App\Models\Municipalidad;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suspende una municipalidad activa: su personal pasa a solo lectura desde su siguiente
 * petición (FR-003, FR-004, R-06). Es reversible y no toca ningún cronograma (FR-004b). La
 * transición se decide sobre la fila bloqueada en el Primary, nunca sobre una convocatoria.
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

            $this->auditor->registrar('municipalidad.suspendida', $municipalidad);

            // El portal muestra el estado de la municipalidad (FR-034).
            $this->catalogo->invalidarMunicipalidad($municipalidad);

            return $municipalidad;
        });
    }
}
