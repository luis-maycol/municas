<?php

namespace App\Actions\Convocatorias;

use App\Models\Convocatoria;
use App\Models\Puesto;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia el orden de los puestos de la convocatoria (FR-003). La lista recibida debe tener
 * exactamente los puestos actuales: si otra pestaña agregó o quitó uno, se pide recargar.
 */
class OrdenarPuestos
{
    public const string LISTA_DESACTUALIZADA = 'La lista de puestos cambió. Hay que recargar la página para ordenarlos de nuevo.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @param  list<int>  $ids  en el orden nuevo
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, array $ids, int $version, ?string $feDeErratas = null): void
    {
        DB::transaction(function () use ($convocatoria, $ids, $version, $feDeErratas): void {
            $comunicado = $this->guarda->paraEditar($convocatoria, $version, $feDeErratas, 'puestos');

            $actuales = Puesto::query()->where('convocatoria_id', $convocatoria->id)->pluck('id')->sort()->values()->all();
            $recibidos = $ids;
            sort($recibidos);

            if ($actuales !== $recibidos) {
                throw ValidationException::withMessages(['ids' => self::LISTA_DESACTUALIZADA]);
            }

            foreach ($ids as $indice => $id) {
                Puesto::query()->whereKey($id)->update(['orden' => $indice + 1]);
            }

            $this->auditor->registrar('convocatoria.editada', $convocatoria, [
                'seccion' => 'puestos',
                'operacion' => 'puestos_reordenados',
                'orden' => $ids,
                ...$comunicado ? ['fe_de_erratas_id' => $comunicado->id] : [],
            ]);
        });
    }
}
