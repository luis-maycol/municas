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
 * Da de baja una municipalidad activa o suspendida (FR-003, FR-004c, R-06). La baja es lógica
 * y definitiva: no se borra ninguna fila y la municipalidad no vuelve a otro estado.
 */
class DarDeBajaMunicipalidad
{
    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * @throws ValidationException si la municipalidad ya está de baja
     */
    public function ejecutar(Municipalidad $municipalidad): Municipalidad
    {
        return DB::transaction(function () use ($municipalidad): Municipalidad {
            $municipalidad = Municipalidad::query()->lockForUpdate()->findOrFail($municipalidad->id);

            if ($municipalidad->estaDeBaja()) {
                throw ValidationException::withMessages([
                    'estado' => 'La municipalidad ya está de baja: la baja es definitiva.',
                ]);
            }

            $estadoAnterior = $municipalidad->estado;

            $municipalidad->forceFill([
                'estado' => EstadoMunicipalidad::DeBaja,
                'dada_de_baja_en' => $this->reloj->ahora(),
            ])->save();

            $this->auditor->registrar('municipalidad.dada_de_baja', $municipalidad, [
                'estado_anterior' => $estadoAnterior->value,
            ]);

            // El portal muestra el estado de la municipalidad (FR-034).
            $this->catalogo->invalidarMunicipalidad($municipalidad);

            return $municipalidad;
        });
    }
}
