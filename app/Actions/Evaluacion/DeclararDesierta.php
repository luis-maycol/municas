<?php

namespace App\Actions\Evaluacion;

use App\Actions\Convocatorias\GuardaDeConvocatoria;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoCurricular;
use App\Enums\EstadoPostulacion;
use App\Enums\EstadoReclamo;
use App\Enums\EtapaDeResultados;
use App\Enums\TipoComunicado;
use App\Jobs\AvisarConvocatoriaConcluida;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Declara desierta la convocatoria con un motivo (FR-036, R-110), con el mismo patrón que
 * `CancelarConvocatoria` de la 004: `UPDATE` condicional de estado y `version` y, en la misma
 * transacción, el comunicado de sistema `Desierta`. Solo si la postulación ya cerró y no hubo
 * postulaciones enviadas, o la curricular ya se publicó, su plazo y sus reclamos terminaron, no
 * quedan correcciones sin publicar y ninguna postulación de ningún puesto es apta.
 * `motivoDeBloqueo()` es la misma comprobación sin escribir, para las pantallas.
 */
class DeclararDesierta
{
    /** Estados guardados desde los que se puede declarar (FR-017): el comando de transiciones puede ir atrasado. */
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
     * Por qué todavía no se puede declarar desierta, o `null` si nada lo impide. Lee del Primary.
     */
    public function motivoDeBloqueo(Convocatoria $convocatoria): ?string
    {
        $actual = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();
        $ahora = $this->reloj->ahora();
        $efectivo = EstadoEfectivo::de($actual, $ahora);

        if (! in_array($efectivo, [EstadoConvocatoria::Cerrada, EstadoConvocatoria::EnEvaluacion], true)) {
            return $efectivo->esFinal() ? 'La convocatoria ya concluyó.' : 'Solo se declara desierta después del cierre de la postulación.';
        }

        $enviadas = Postulacion::query()->where('convocatoria_id', $convocatoria->id)->where('estado', EstadoPostulacion::Enviada)->useWritePdo()->count();

        if ($enviadas === 0) {
            return null;
        }

        $publicacion = Publicacion::query()
            ->with('acta')
            ->where('convocatoria_id', $convocatoria->id)
            ->where('etapa', EtapaDeResultados::Curricular)
            ->orderByDesc('numero')
            ->useWritePdo()
            ->first();

        if ($publicacion === null) {
            return 'Primero se publican los resultados de la evaluación curricular.';
        }

        if ($publicacion->reclamos_fin_en !== null && $ahora < $publicacion->reclamos_fin_en) {
            $ultimo = $publicacion->reclamos_fin_en->setTimezone('America/Lima')->subMinute();

            return "El plazo de reclamos de la evaluación curricular sigue abierto hasta las {$ultimo->format('H:i')}:59 del {$ultimo->format('d/m/Y')}.";
        }

        $sinResolver = Reclamo::query()->where('convocatoria_id', $convocatoria->id)->where('estado', EstadoReclamo::Presentado)->useWritePdo()->count();

        if ($sinResolver > 0) {
            return $sinResolver === 1 ? 'Hay 1 reclamo sin resolver.' : "Hay {$sinResolver} reclamos sin resolver.";
        }

        if (! hash_equals($publicacion->acta->huella_resultados, $this->resultados->huella($this->resultados->instantanea($convocatoria, EtapaDeResultados::Curricular)))) {
            return 'Hay correcciones sin publicar: falta publicar de nuevo los resultados curriculares.';
        }

        $aptas = Evaluacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado_curricular', EstadoCurricular::Apta)
            ->whereHas('postulacion', fn ($consulta) => $consulta->where('estado', EstadoPostulacion::Enviada))
            ->useWritePdo()
            ->count();

        return $aptas > 0
            ? 'Hay postulaciones aptas: la convocatoria sigue con la entrevista y los resultados finales.'
            : null;
    }

    /**
     * @throws ValidationException con el motivo en `desierta` o `version`
     */
    public function ejecutar(Convocatoria $convocatoria, string $motivo, int $version, User $actor): void
    {
        DB::transaction(function () use ($convocatoria, $motivo, $version, $actor): void {
            $this->guarda->bloquear($convocatoria);

            $bloqueo = $this->motivoDeBloqueo($convocatoria);

            if ($bloqueo !== null) {
                throw ValidationException::withMessages(['desierta' => $bloqueo]);
            }

            $anterior = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->value('estado');

            $actualizadas = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('version', $version)
                ->whereIn('estado', self::DE_ORIGEN)
                ->increment('version', 1, ['estado' => EstadoConvocatoria::Desierta]);

            if ($actualizadas === 0) {
                throw ValidationException::withMessages(['version' => GuardaDeConvocatoria::CAMBIO_CONCURRENTE]);
            }

            $comunicado = $convocatoria->comunicados()->create([
                'tipo' => TipoComunicado::Desierta,
                'titulo' => 'Convocatoria declarada desierta',
                'texto' => "Se declara desierta la convocatoria {$convocatoria->codigo}. Motivo: {$motivo}",
                'documento_id' => null,
                'publicado_por' => $actor->id,
                'publicado_en' => $this->reloj->ahora(),
            ]);

            $this->auditor->registrar('convocatoria.desierta', $convocatoria, [
                'estado_anterior' => $anterior instanceof EstadoConvocatoria ? $anterior->value : (string) $anterior,
                'estado_nuevo' => EstadoConvocatoria::Desierta->value,
                'comunicado_id' => $comunicado->id,
            ]);

            AvisarConvocatoriaConcluida::dispatch($convocatoria->tenant_id, $convocatoria->id);

            $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);
        });
    }
}
