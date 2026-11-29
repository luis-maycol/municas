<?php

namespace App\Actions\Convocatorias;

use App\Models\Convocatoria;
use App\Services\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda las 14 fechas del cronograma en UTC (FR-007, FR-008, R-63). En borrador se acepta
 * incompleto; publicada y antes del inicio, solo con fe de erratas y sin dejar de cumplir
 * FR-019 ni mover el inicio al pasado (FR-006). La auditoría guarda cada fecha cambiada antes
 * y después, en UTC.
 */
class GuardarCronograma
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @param  array<string, CarbonImmutable|null>  $fechas
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, array $fechas, int $version, ?string $feDeErratas = null): Convocatoria
    {
        return DB::transaction(function () use ($convocatoria, $fechas, $version, $feDeErratas): Convocatoria {
            $comunicado = $this->guarda->paraEditar($convocatoria, $version, $feDeErratas, 'cronograma');

            $antes = $this->comoTexto($convocatoria);
            $convocatoria->fill(array_intersect_key($fechas, array_flip(Convocatoria::CRONOGRAMA)))->save();
            $despues = $this->comoTexto($convocatoria);
            $cambiados = array_keys(array_diff_assoc($despues, $antes) + array_diff_assoc($antes, $despues));
            $cambiados = array_values(array_intersect(Convocatoria::CRONOGRAMA, $cambiados));

            $this->auditor->registrar('convocatoria.editada', $convocatoria, [
                'seccion' => 'cronograma',
                'campos' => $cambiados,
                'antes' => array_intersect_key($antes, array_flip($cambiados)),
                'despues' => array_intersect_key($despues, array_flip($cambiados)),
                ...$comunicado ? ['fe_de_erratas_id' => $comunicado->id] : [],
            ]);

            $this->guarda->verificarQueSigaCompleta($convocatoria);

            return $convocatoria;
        });
    }

    /**
     * @return array<string, string|null>
     */
    private function comoTexto(Convocatoria $convocatoria): array
    {
        $valores = [];

        foreach (Convocatoria::CRONOGRAMA as $campo) {
            $instante = $convocatoria->getAttribute($campo);
            $valores[$campo] = $instante instanceof CarbonImmutable ? $instante->utc()->toIso8601String() : null;
        }

        return $valores;
    }
}
