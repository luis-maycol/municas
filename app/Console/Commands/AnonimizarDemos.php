<?php

namespace App\Console\Commands;

use App\Actions\Demos\AnonimizarSolicitudDemo;
use App\Models\SolicitudDemo;
use App\Services\Auditor;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Anonimiza las solicitudes de demo que cumplieron el plazo de conservación (FR-022, FR-022b,
 * R-27). El límite sale de la hora de la BD menos `demo_conservacion_meses`, sin desbordar el
 * mes (como `INTERVAL n MONTH` de MySQL). Es repetible y recupera los días en que no corrió;
 * cada ejecución se audita una sola vez con la cantidad y los identificadores, también con 0.
 */
#[Signature('municas:anonimizar-demos')]
#[Description('Anonimiza las solicitudes de demo que cumplieron su plazo de conservación')]
class AnonimizarDemos extends Command
{
    public function handle(RelojDeBaseDeDatos $reloj, AnonimizarSolicitudDemo $anonimizar, Auditor $auditor, MunicipalidadActual $municipalidadActual): int
    {
        $limite = $reloj->ahora()->subMonthsNoOverflow((int) config('municas.demo_conservacion_meses'));

        /** @var list<int> $ids */
        $ids = [];

        SolicitudDemo::query()
            ->whereNull('anonimizada_en')
            ->where('recibida_en', '<=', $limite->format('Y-m-d H:i:s.u'))
            ->chunkById(100, function (Collection $solicitudes) use ($anonimizar, &$ids): void {
                foreach ($solicitudes as $solicitud) {
                    if ($anonimizar->ejecutar($solicitud, auditar: false)) {
                        $ids[] = $solicitud->id;
                    }
                }
            });

        // Auditoria tiene tenant: la acción de plataforma se escribe en un contexto global declarado.
        $municipalidadActual->sinAislamiento(
            fn () => $auditor->registrar('demo.anonimizacion_programada', null, ['cantidad' => count($ids), 'ids' => $ids]),
        );

        $this->info(count($ids) === 1 ? 'Se anonimizó 1 solicitud de demo.' : 'Se anonimizaron '.count($ids).' solicitudes de demo.');

        return self::SUCCESS;
    }
}
