<?php

namespace App\Actions\Municipalidades;

use App\Enums\EstadoMunicipalidad;
use App\Models\Municipalidad;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reactiva una municipalidad suspendida: su personal recupera la edición con los mismos datos
 * (FR-003, R-06). No toca ningún cronograma: si un cierre ya pasó, RRHH registra una prórroga
 * en la feature de convocatorias (FR-004b).
 */
class ReactivarMunicipalidad
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * @throws ValidationException si la municipalidad no está suspendida
     */
    public function ejecutar(Municipalidad $municipalidad): Municipalidad
    {
        return DB::transaction(function () use ($municipalidad): Municipalidad {
            $municipalidad = Municipalidad::query()->lockForUpdate()->findOrFail($municipalidad->id);

            if (! $municipalidad->estaSuspendida()) {
                throw ValidationException::withMessages([
                    'estado' => "Solo se puede reactivar una municipalidad suspendida; esta está «{$municipalidad->estado->etiqueta()}».",
                ]);
            }

            $municipalidad->forceFill([
                'estado' => EstadoMunicipalidad::Activa,
                'suspendida_en' => null,
            ])->save();

            $this->auditor->registrar('municipalidad.reactivada', $municipalidad);

            // El portal muestra el estado de la municipalidad (FR-034).
            $this->catalogo->invalidarMunicipalidad($municipalidad);

            return $municipalidad;
        });
    }
}
