<?php

namespace App\Actions\Convocatorias;

use App\Http\Requests\Rrhh\GuardarConvocatoriaRequest;
use App\Models\Convocatoria;
use App\Services\Auditor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea un borrador con código y objeto en la municipalidad actual (FR-001). El `tenant_id` lo
 * asigna BelongsToTenant; el `UNIQUE (tenant_id, codigo)` decide ante dos envíos simultáneos.
 */
class CrearConvocatoria
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @param  array{codigo: string, objeto: string}  $datos
     *
     * @throws ValidationException si el código ya existe en la municipalidad.
     */
    public function ejecutar(array $datos): Convocatoria
    {
        try {
            return DB::transaction(function () use ($datos): Convocatoria {
                $convocatoria = Convocatoria::query()->create($datos);

                $this->auditor->registrar('convocatoria.creada', $convocatoria, ['codigo' => $convocatoria->codigo]);

                return $convocatoria;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => GuardarConvocatoriaRequest::CODIGO_REPETIDO]);
        }
    }
}
