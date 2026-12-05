<?php

namespace App\Console\Commands;

use App\Enums\EstadoSustento;
use App\Models\Postulacion;
use App\Models\Sustento;
use App\Services\AlmacenDeDocumentos;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Borra los sustentos que ya no hacen falta (FR-017, R-87), comparando con la hora de la BD:
 * (a) los `pendiente` de más de `sustentos_sin_uso_horas`; (b) los desvinculados hace más de ese
 * tiempo que no están en ninguna versión; (c) los que nunca se enviaron,
 * `sustentos_no_enviados_dias` después del cierre; (d) los que solo están en versiones
 * reemplazadas, `sustentos_reemplazados_dias` después del cierre.
 * Los de una versión vigente nunca se borran, tampoco si la postulación se retiró.
 *
 * Borra el objeto y marca `borrado_en`; la fila se conserva con su huella. Corre en un contexto
 * global declarado, con `tenant_id` explícito por fila, y es repetible: una segunda corrida no
 * encuentra filas. Si un objeto no se puede borrar, la fila queda para la siguiente corrida.
 */
#[Signature('municas:limpiar-sustentos')]
#[Description('Borra del almacenamiento los sustentos de postulantes que ya no hacen falta')]
class LimpiarSustentos extends Command
{
    public function handle(RelojDeBaseDeDatos $reloj, AlmacenDeDocumentos $almacen, MunicipalidadActual $municipalidadActual): int
    {
        $borrados = $municipalidadActual->sinAislamiento(function () use ($reloj, $almacen): int {
            $ahora = $reloj->ahora();
            $borrados = 0;

            $this->sinUso($ahora)->chunkById(100, function (Collection $sustentos) use ($ahora, $reloj, $almacen, &$borrados): void {
                foreach ($sustentos as $sustento) {
                    try {
                        $borrados += $this->borrar($sustento, $ahora, $reloj, $almacen);
                    } catch (Throwable $error) {
                        report($error);
                    }
                }
            });

            return $borrados;
        });

        $this->info($borrados === 1 ? 'Se borró 1 sustento.' : "Se borraron {$borrados} sustentos.");

        return self::SUCCESS;
    }

    /**
     * Sustentos no borrados que cumplen alguna de las cuatro reglas de R-87.
     *
     * @return Builder<Sustento>
     */
    private function sinUso(CarbonImmutable $ahora): Builder
    {
        $limiteSinUso = $ahora->subHours((int) config('municas.sustentos_sin_uso_horas'));
        $limiteNoEnviados = $ahora->subDays((int) config('municas.sustentos_no_enviados_dias'));
        $limiteReemplazados = $ahora->subDays((int) config('municas.sustentos_reemplazados_dias'));

        return Sustento::query()
            ->whereNull('borrado_en')
            ->where(fn (Builder $reglas) => $reglas
                // (a), (b) y (c): no está en ninguna versión enviada.
                ->where(fn (Builder $sinVersion) => $sinVersion
                    ->whereDoesntHave('versiones')
                    ->where(fn (Builder $regla) => $regla
                        ->where(fn (Builder $pendiente) => $pendiente
                            ->where('estado', EstadoSustento::Pendiente)
                            ->where('created_at', '<', $limiteSinUso))
                        ->orWhere('desvinculado_en', '<', $limiteSinUso)
                        ->orWhereHas('postulacion.convocatoria', fn (Builder $convocatoria) => $convocatoria
                            ->where('postulacion_cierre_en', '<=', $limiteNoEnviados))))
                // (d): está en versiones, y ninguna es la vigente de su postulación.
                ->orWhere(fn (Builder $reemplazado) => $reemplazado
                    ->whereHas('versiones')
                    ->whereDoesntHave('versiones', fn (Builder $version) => $version
                        ->whereHas('postulacion', fn (Builder $postulacion) => $postulacion
                            ->whereColumn('postulaciones.version_vigente_id', 'versiones_postulacion.id')))
                    ->whereHas('postulacion.convocatoria', fn (Builder $convocatoria) => $convocatoria
                        ->where('postulacion_cierre_en', '<=', $limiteReemplazados))));
    }

    /**
     * Bloquea la postulación (como el envío, nunca la convocatoria) y vuelve a comprobar las reglas
     * antes de borrar: un envío que aún no confirmaba pudo incluir el sustento.
     *
     * @return int 1 si se borró; 0 si ya no correspondía
     */
    private function borrar(Sustento $candidato, CarbonImmutable $ahora, RelojDeBaseDeDatos $reloj, AlmacenDeDocumentos $almacen): int
    {
        return DB::transaction(function () use ($candidato, $ahora, $reloj, $almacen): int {
            Postulacion::query()
                ->where('tenant_id', $candidato->tenant_id)
                ->whereKey($candidato->postulacion_id)
                ->lockForUpdate()
                ->first();

            $sustento = $this->sinUso($ahora)
                ->where('tenant_id', $candidato->tenant_id)
                ->whereKey($candidato->id)
                ->useWritePdo()
                ->first();

            if ($sustento === null) {
                return 0;
            }

            $almacen->borrar($sustento->clave);

            return Sustento::query()
                ->where('tenant_id', $sustento->tenant_id)
                ->whereKey($sustento->id)
                ->update(['borrado_en' => $reloj->expresionAhora()]);
        });
    }
}
