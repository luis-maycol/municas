<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina un borrador que nunca se publicó con todos sus hijos (FR-004, data-model.md
 * §Eliminación de un borrador). Todas las claves foráneas son `restrictOnDelete` (Principio
 * IV): el borrado es explícito y en orden, nunca en cascada. La primera sentencia es la guarda
 * `estado = 'borrador' AND publicada_en IS NULL`, que también bloquea la fila hasta el commit.
 */
class EliminarBorrador
{
    public const string YA_PUBLICADA = 'Una convocatoria que se publicó no se puede eliminar.';

    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @throws ValidationException si la convocatoria se publicó alguna vez.
     */
    public function ejecutar(Convocatoria $convocatoria): void
    {
        DB::transaction(function () use ($convocatoria): void {
            $reservada = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('estado', EstadoConvocatoria::Borrador)
                ->whereNull('publicada_en')
                ->increment('version');

            if ($reservada === 0) {
                throw ValidationException::withMessages(['convocatoria' => self::YA_PUBLICADA]);
            }

            // Las copias de este borrador quedan sin origen (FR-028).
            Convocatoria::query()->where('origen_id', $convocatoria->id)->update(['origen_id' => null]);

            $puestos = Puesto::query()->where('convocatoria_id', $convocatoria->id)->select('id');

            Requisito::query()->whereIn('puesto_id', $puestos)->delete();
            Puesto::query()->where('convocatoria_id', $convocatoria->id)->delete();

            Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('estado', EstadoConvocatoria::Borrador)
                ->whereNull('publicada_en')
                ->delete();

            $this->auditor->registrar('convocatoria.eliminada', $convocatoria, ['codigo' => $convocatoria->codigo]);
        });
    }
}
