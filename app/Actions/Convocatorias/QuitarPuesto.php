<?php

namespace App\Actions\Convocatorias;

use App\Models\Convocatoria;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quita un puesto con sus requisitos (FR-002). El borrado es explícito, en orden: primero los
 * requisitos y luego el puesto (`restrictOnDelete`, Principio IV).
 */
class QuitarPuesto
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, Puesto $puesto, int $version, ?string $feDeErratas = null): void
    {
        DB::transaction(function () use ($convocatoria, $puesto, $version, $feDeErratas): void {
            $comunicado = $this->guarda->paraEditar($convocatoria, $version, $feDeErratas, 'puestos');

            Requisito::query()->where('puesto_id', $puesto->id)->delete();
            Puesto::query()->whereKey($puesto->id)->where('convocatoria_id', $convocatoria->id)->delete();

            $this->auditor->registrar('convocatoria.editada', $convocatoria, [
                'seccion' => 'puestos',
                'operacion' => 'puesto_quitado',
                'puesto_id' => $puesto->id,
                'cargo' => $puesto->cargo,
                ...$comunicado ? ['fe_de_erratas_id' => $comunicado->id] : [],
            ]);

            $this->guarda->verificarQueSigaCompleta($convocatoria);
        });
    }
}
