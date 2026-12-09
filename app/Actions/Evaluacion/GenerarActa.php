<?php

namespace App\Actions\Evaluacion;

use App\Enums\EtapaDeResultados;
use App\Jobs\GenerarActa as GenerarPdfDelActa;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\User;
use App\Services\ArmadoDeCalculo;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Genera el acta de una etapa (FR-020, FR-022, R-103). En los finales, un empate sin resolver que
 * cruza el límite de ganadores o de accesitarios la impide (FR-017). Dentro del candado de `procesos_seleccion`
 * comprueba que todas las postulaciones estén evaluadas, congela la instantánea de los resultados
 * con el comité vigente y, si la última acta ya tiene esa misma huella, la devuelve (idempotente);
 * si no, inserta la siguiente con la hora de la BD. El PDF lo genera el job en cola. Las actas
 * anteriores se conservan: un cambio de resultados no las borra, solo las deja no vigentes.
 */
class GenerarActa
{
    public const string SIN_APTAS = 'No hay postulaciones aptas: si ninguna lo es, declara la convocatoria desierta.';

    public const string EMPATE_SIN_RESOLVER = 'Hay un empate sin resolver entre ganadores, accesitarios o aprobados: el comité debe desempatar antes de generar el acta.';

    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly ResultadosDeEtapa $resultados,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
        private readonly ArmadoDeCalculo $armado,
    ) {}

    /**
     * @throws ValidationException con el motivo en `etapa` si falta evaluar alguna postulación
     */
    public function ejecutar(Convocatoria $convocatoria, EtapaDeResultados $etapa, User $actor): Acta
    {
        return DB::transaction(function () use ($convocatoria, $etapa, $actor): Acta {
            $this->guarda->bloquear($convocatoria);

            $avance = $this->resultados->completa($convocatoria, $etapa);

            if ($avance->total === 0) {
                throw ValidationException::withMessages(['etapa' => $etapa === EtapaDeResultados::Finales ? self::SIN_APTAS : 'No hay postulaciones enviadas que evaluar.']);
            }

            if (! $avance->completa()) {
                throw ValidationException::withMessages(['etapa' => $avance->mensajeDeFaltantes()]);
            }

            if ($etapa === EtapaDeResultados::Finales && $this->armado->calcular($convocatoria)->hayEmpateQueCruzaElLimite()) {
                throw ValidationException::withMessages(['etapa' => self::EMPATE_SIN_RESOLVER]);
            }

            $instantanea = $this->resultados->instantanea($convocatoria, $etapa);
            $huella = $this->resultados->huella($instantanea);

            $ultima = Acta::query()
                ->where('convocatoria_id', $convocatoria->id)
                ->where('etapa', $etapa)
                ->orderByDesc('numero')
                ->useWritePdo()
                ->first();

            if ($ultima !== null && hash_equals($ultima->huella_resultados, $huella)) {
                if ($ultima->pdf_clave === null) {
                    GenerarPdfDelActa::dispatch($convocatoria->tenant_id, $ultima->id);
                }

                return $ultima;
            }

            $id = Acta::query()->insertGetId([
                'tenant_id' => $convocatoria->tenant_id,
                'convocatoria_id' => $convocatoria->id,
                'etapa' => $etapa->value,
                'numero' => ($ultima->numero ?? 0) + 1,
                'resultados' => json_encode($instantanea, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'huella_resultados' => $huella,
                'generada_por' => $actor->id,
                'generada_en' => $this->reloj->expresionAhora(),
                'created_at' => $this->reloj->expresionAhora(),
            ]);

            $acta = Acta::query()->useWritePdo()->findOrFail($id);

            $this->auditor->registrar('acta.generada', $acta, [
                'etapa' => $etapa->value,
                'numero' => $acta->numero,
                'huella' => $huella,
                'postulaciones' => $avance->total,
            ]);

            GenerarPdfDelActa::dispatch($convocatoria->tenant_id, $acta->id);

            return $acta;
        });
    }
}
