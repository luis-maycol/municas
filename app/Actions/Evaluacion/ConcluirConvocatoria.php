<?php

namespace App\Actions\Evaluacion;

use App\Actions\Convocatorias\GuardaDeConvocatoria;
use App\Enums\CondicionFinal;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoReclamo;
use App\Enums\EtapaDeResultados;
use App\Jobs\AvisarConvocatoriaConcluida;
use App\Models\Convocatoria;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Models\User;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Concluye la convocatoria (FR-035, R-110): `en_evaluacion` pasa a `finalizada` si hay al menos
 * un ganador, o a `desierta` si ninguno. Dentro del candado de `procesos_seleccion` exige la
 * publicación vigente de los finales, su plazo de reclamos vencido (hora de la BD), ningún
 * reclamo presentado y que los resultados actuales sean los publicados (sin correcciones sin
 * publicar). El cambio de estado es un `UPDATE` condicional sobre la `version` y los estados de
 * origen, como en la 004 (R-66). `motivoDeBloqueo()` es lo mismo sin escribir, para las pantallas.
 */
class ConcluirConvocatoria
{
    /** Estados guardados desde los que se puede concluir: el comando de transiciones puede ir atrasado. */
    private const array DE_ORIGEN = [
        EstadoConvocatoria::Publicada,
        EstadoConvocatoria::EnPostulacion,
        EstadoConvocatoria::Cerrada,
        EstadoConvocatoria::EnEvaluacion,
    ];

    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly ResultadosDeEtapa $resultados,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * Por qué todavía no se puede concluir, o `null` si nada lo impide. Lee del Primary.
     */
    public function motivoDeBloqueo(Convocatoria $convocatoria): ?string
    {
        $actual = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();
        $ahora = $this->reloj->ahora();

        if (EstadoEfectivo::de($actual, $ahora) !== EstadoConvocatoria::EnEvaluacion) {
            return $actual->estado->esFinal() ? 'La convocatoria ya concluyó.' : 'La convocatoria no está en evaluación.';
        }

        $publicacion = $this->publicacionDeFinales($convocatoria);

        if ($publicacion === null) {
            return 'Primero se publican los resultados finales.';
        }

        $fin = $publicacion->reclamos_fin_en;

        if ($fin !== null && $ahora < $fin) {
            $ultimo = $fin->setTimezone('America/Lima')->subMinute();

            return "El plazo de reclamos de los resultados finales sigue abierto hasta las {$ultimo->format('H:i')}:59 del {$ultimo->format('d/m/Y')}.";
        }

        $sinResolver = $this->reclamosSinResolverPorEtapa($convocatoria);

        if ($sinResolver !== []) {
            return implode(' ', array_map(
                fn (string $etapa, int $total): string => $total === 1
                    ? "Hay 1 reclamo sin resolver {$etapa}."
                    : "Hay {$total} reclamos sin resolver {$etapa}.",
                array_keys($sinResolver),
                array_values($sinResolver),
            ));
        }

        return $this->sonLosResultadosPublicados($convocatoria, $publicacion)
            ? null
            : 'Hay correcciones sin publicar: falta generar el acta nueva y publicar de nuevo los resultados finales.';
    }

    /**
     * @throws ValidationException con el motivo en `concluir` o `version`
     */
    public function ejecutar(Convocatoria $convocatoria, int $version, User $actor): EstadoConvocatoria
    {
        return DB::transaction(function () use ($convocatoria, $version, $actor): EstadoConvocatoria {
            $this->guarda->bloquear($convocatoria);

            $motivo = $this->motivoDeBloqueo($convocatoria);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['concluir' => $motivo]);
            }

            $publicacion = $this->publicacionDeFinales($convocatoria);
            abort_if($publicacion === null, 404);

            $ganadores = ResultadoPublicado::query()
                ->where('publicacion_id', $publicacion->id)
                ->where('resultado', CondicionFinal::Ganador->value)
                ->useWritePdo()
                ->count();
            $destino = $ganadores > 0 ? EstadoConvocatoria::Finalizada : EstadoConvocatoria::Desierta;
            $anterior = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->value('estado');

            $actualizadas = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('version', $version)
                ->whereIn('estado', self::DE_ORIGEN)
                ->increment('version', 1, ['estado' => $destino]);

            if ($actualizadas === 0) {
                throw ValidationException::withMessages(['version' => GuardaDeConvocatoria::CAMBIO_CONCURRENTE]);
            }

            $this->auditor->registrar('convocatoria.concluida', $convocatoria, [
                'estado_anterior' => $anterior instanceof EstadoConvocatoria ? $anterior->value : (string) $anterior,
                'estado_nuevo' => $destino->value,
                'ganadores' => $ganadores,
                'publicacion_numero' => $publicacion->numero,
                'actor' => $actor->id,
            ]);

            AvisarConvocatoriaConcluida::dispatch($convocatoria->tenant_id, $convocatoria->id);

            $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);

            return $destino;
        });
    }

    /**
     * Reclamos `presentado` de la convocatoria, por etapa («de la evaluación curricular»).
     *
     * @return array<string, int>
     */
    private function reclamosSinResolverPorEtapa(Convocatoria $convocatoria): array
    {
        $porEtapa = [];

        foreach (Reclamo::query()->with('publicacion')->where('convocatoria_id', $convocatoria->id)->where('estado', EstadoReclamo::Presentado)->useWritePdo()->get() as $reclamo) {
            $etapa = $reclamo->publicacion->etapa->deLaEtapa();
            $porEtapa[$etapa] = ($porEtapa[$etapa] ?? 0) + 1;
        }

        return $porEtapa;
    }

    private function publicacionDeFinales(Convocatoria $convocatoria): ?Publicacion
    {
        return Publicacion::query()
            ->with('acta')
            ->where('convocatoria_id', $convocatoria->id)
            ->where('etapa', EtapaDeResultados::Finales)
            ->orderByDesc('numero')
            ->useWritePdo()
            ->first();
    }

    /**
     * La huella de los resultados actuales es la del acta que se publicó.
     */
    private function sonLosResultadosPublicados(Convocatoria $convocatoria, Publicacion $publicacion): bool
    {
        if (! $this->resultados->completa($convocatoria, EtapaDeResultados::Finales)->completa()) {
            return false;
        }

        return hash_equals($publicacion->acta->huella_resultados, $this->resultados->huella($this->resultados->instantanea($convocatoria, EtapaDeResultados::Finales)));
    }
}
