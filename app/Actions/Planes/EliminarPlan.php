<?php

namespace App\Actions\Planes;

use App\Models\Plan;
use App\Services\Auditor;
use App\Services\CatalogoDePlanes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina un plan que nadie usa (FR-004, R-22). Un plan asignado a una municipalidad o referido
 * por una solicitud de cambio solo puede ocultarse: se comprueban las municipalidades y, para
 * cualquier otra referencia, la FK `restrictOnDelete` de MySQL rechaza el borrado y se responde
 * con el mismo mensaje.
 */
class EliminarPlan
{
    private const EN_USO = 'Este plan está en uso; solo puede ocultarse';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly CatalogoDePlanes $catalogo,
    ) {}

    /**
     * @throws ValidationException si el plan está en uso.
     */
    public function ejecutar(Plan $plan): void
    {
        if ($plan->municipalidades()->exists()) {
            throw ValidationException::withMessages(['plan' => self::EN_USO]);
        }

        try {
            DB::transaction(function () use ($plan): void {
                // Después del commit, como al guardar (spec 003, FR-041).
                DB::afterCommit(fn () => $this->catalogo->olvidarCache());

                $plan->delete();

                $this->auditor->registrar('plan.eliminado', $plan, ['nombre' => $plan->nombre]);
            });
        } catch (QueryException $excepcion) {
            // 1451: «Cannot delete or update a parent row: a foreign key constraint fails».
            if (($excepcion->errorInfo[1] ?? null) === 1451) {
                throw ValidationException::withMessages(['plan' => self::EN_USO]);
            }

            throw $excepcion;
        }
    }
}
