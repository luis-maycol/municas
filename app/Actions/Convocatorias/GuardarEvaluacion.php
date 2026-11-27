<?php

namespace App\Actions\Convocatorias;

use App\Enums\TipoEtapaEvaluacion;
use App\Models\Convocatoria;
use App\Models\EtapaEvaluacion;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda la configuración de la evaluación (FR-011, FR-012): una fila por etapa evaluable
 * (`UNIQUE (convocatoria_id, tipo)`) y las bonificaciones de la convocatoria. Los `CHECK` de
 * `etapas_evaluacion` respaldan los rangos que valida el formulario.
 *
 * @phpstan-import-type EtapaDelFormulario from \App\Http\Requests\Rrhh\GuardarEvaluacionRequest
 */
class GuardarEvaluacion
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @param  array<string, EtapaDelFormulario>  $etapas  por tipo de etapa
     * @param  array{bonificacion_discapacidad?: bool, bonificacion_ffaa?: bool}  $bonificaciones
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, array $etapas, array $bonificaciones, int $version, ?string $feDeErratas = null): void
    {
        DB::transaction(function () use ($convocatoria, $etapas, $bonificaciones, $version, $feDeErratas): void {
            $comunicado = $this->guarda->paraEditar($convocatoria, $version, $feDeErratas, 'evaluación');

            $antes = $this->resumen($convocatoria);

            foreach ($etapas as $tipo => $etapa) {
                $convocatoria->etapasEvaluacion()->updateOrCreate(['tipo' => TipoEtapaEvaluacion::from($tipo)], $etapa);
            }

            if ($bonificaciones !== []) {
                $convocatoria->fill($bonificaciones)->save();
            }

            $this->auditor->registrar('convocatoria.editada', $convocatoria, [
                'seccion' => 'evaluacion',
                'antes' => $antes,
                'despues' => $this->resumen($convocatoria),
                ...$comunicado ? ['fe_de_erratas_id' => $comunicado->id] : [],
            ]);

            $this->guarda->verificarQueSigaCompleta($convocatoria);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function resumen(Convocatoria $convocatoria): array
    {
        $etapas = EtapaEvaluacion::query()->where('convocatoria_id', $convocatoria->id)->get();

        return [
            'etapas' => $etapas->mapWithKeys(fn (EtapaEvaluacion $etapa): array => [$etapa->tipo->value => [
                'peso_porcentaje' => $etapa->peso_porcentaje,
                'puntaje_maximo' => $etapa->puntaje_maximo,
                'puntaje_minimo' => $etapa->puntaje_minimo,
            ]])->all(),
            'bonificacion_discapacidad' => $convocatoria->bonificacion_discapacidad,
            'bonificacion_ffaa' => $convocatoria->bonificacion_ffaa,
        ];
    }
}
