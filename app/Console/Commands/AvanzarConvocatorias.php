<?php

namespace App\Console\Commands;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Transiciones automáticas del cronograma (FR-017, FR-018, FR-021, R-65), cada minuto y con la
 * hora de la BD. Por cada transición, en este orden, lee los `id` candidatos y actualiza cada
 * fila con su estado de origen y `columna <= CURRENT_TIMESTAMP(6)` en el mismo `WHERE`: una
 * prórroga simultánea gana, porque si el cierre ya cambió la fila no cumple la condición. El
 * orden pone al día en una sola corrida una convocatoria atrasada, y una segunda corrida no
 * encuentra filas. Cada cambio se audita con el `tenant_id` explícito y borra la caché del
 * portal después del commit. Corre en un contexto global declarado (Console/Commands).
 */
#[Signature('municas:avanzar-convocatorias')]
#[Description('Mueve las convocatorias a «En postulación», «Cerrada» y «En evaluación» según su cronograma')]
class AvanzarConvocatorias extends Command
{
    /**
     * Las únicas transiciones automáticas de FR-017: desde, hacia y la fecha que la provoca.
     *
     * @var list<array{0: EstadoConvocatoria, 1: EstadoConvocatoria, 2: string}>
     */
    private const array TRANSICIONES = [
        [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion, 'postulacion_inicio_en'],
        [EstadoConvocatoria::EnPostulacion, EstadoConvocatoria::Cerrada, 'postulacion_cierre_en'],
        [EstadoConvocatoria::Cerrada, EstadoConvocatoria::EnEvaluacion, 'curricular_inicio_en'],
    ];

    public function handle(RelojDeBaseDeDatos $reloj, Auditor $auditor, CatalogoDeConvocatorias $catalogo, MunicipalidadActual $municipalidadActual): int
    {
        $aplicadas = $municipalidadActual->sinAislamiento(function () use ($reloj, $auditor, $catalogo): int {
            $aplicadas = 0;

            foreach (self::TRANSICIONES as [$desde, $hacia, $columna]) {
                $candidatas = Convocatoria::query()
                    ->useWritePdo()
                    ->where('estado', $desde)
                    ->where($columna, '<=', $reloj->expresionAhora())
                    ->orderBy('id')
                    ->get(['id', 'tenant_id', 'estado', $columna]);

                foreach ($candidatas as $convocatoria) {
                    $aplicadas += $this->transicionar($convocatoria, $desde, $hacia, $columna, $reloj, $auditor, $catalogo);
                }
            }

            return $aplicadas;
        });

        $this->info($aplicadas === 1 ? 'Se aplicó 1 transición.' : "Se aplicaron {$aplicadas} transiciones.");

        return self::SUCCESS;
    }

    /**
     * Un `UPDATE` por fila, con la condición completa en la BD, y su auditoría en la misma
     * transacción. Devuelve 1 si la fila cambió.
     */
    private function transicionar(Convocatoria $convocatoria, EstadoConvocatoria $desde, EstadoConvocatoria $hacia, string $columna, RelojDeBaseDeDatos $reloj, Auditor $auditor, CatalogoDeConvocatorias $catalogo): int
    {
        return DB::transaction(function () use ($convocatoria, $desde, $hacia, $columna, $reloj, $auditor, $catalogo): int {
            $cambiadas = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('estado', $desde)
                ->where($columna, '<=', $reloj->expresionAhora())
                ->increment('version', 1, ['estado' => $hacia]);

            if ($cambiadas === 0) {
                return 0;
            }

            $programada = $convocatoria->getAttribute($columna);

            $auditor->registrar('convocatoria.transicion_automatica', $convocatoria, [
                'estado_anterior' => $desde->value,
                'estado_nuevo' => $hacia->value,
                'programada_en' => $programada instanceof CarbonImmutable ? $programada->toIso8601String() : null,
            ], $convocatoria->tenant_id, sinActor: true);

            $catalogo->invalidarConvocatoria($convocatoria, siempre: true);

            return 1;
        });
    }
}
