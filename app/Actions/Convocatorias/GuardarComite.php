<?php

namespace App\Actions\Convocatorias;

use App\Enums\CargoComite;
use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda el comité de un borrador (FR-013): reemplaza el comité entero con la resolución
 * indicada. Después de publicar, los cambios son reemplazos individuales
 * (`ReemplazarMiembroComite`). Los `UNIQUE` de vigentes respaldan que no haya cargos ni
 * personas repetidos.
 */
class GuardarComite
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @param  array<string, int>  $miembros  id de usuario por cargo
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, array $miembros, string $resolucionNumero, string $resolucionFecha, int $version): void
    {
        DB::transaction(function () use ($convocatoria, $miembros, $resolucionNumero, $resolucionFecha, $version): void {
            $this->guarda->soloEnBorrador($convocatoria, $version);

            ComiteMiembro::query()->where('convocatoria_id', $convocatoria->id)->delete();

            foreach ($miembros as $cargo => $usuarioId) {
                $convocatoria->miembrosComite()->create([
                    'user_id' => $usuarioId,
                    'cargo' => CargoComite::from($cargo),
                    'resolucion_numero' => $resolucionNumero,
                    'resolucion_fecha' => $resolucionFecha,
                ]);

                $this->auditor->registrar('comite.miembro_asignado', $convocatoria, ['cargo' => $cargo, 'user_id' => $usuarioId]);
            }
        });
    }
}
