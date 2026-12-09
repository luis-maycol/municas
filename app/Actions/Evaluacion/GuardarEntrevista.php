<?php

namespace App\Actions\Evaluacion;

use App\Actions\Postulaciones\ConfirmarPostulacion;
use App\Enums\CriterioEntrevista;
use App\Enums\EstadoCurricular;
use App\Enums\EstadoEntrevista;
use App\Enums\EstadoPostulacion;
use App\Enums\EtapaDeResultados;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\Auditor;
use App\Services\CalculadoraDeResultados;
use App\Services\PuntajesDeEntrevista;
use App\Services\ResultadosDeEtapa;
use Illuminate\Validation\ValidationException;

/**
 * Registra la entrevista de una postulación apta: los cuatro criterios en centésimas, o «No se
 * presentó» (FR-010 a FR-013). Todo ocurre dentro del candado de `procesos_seleccion`: comité
 * vigente, ventana de la entrevista (o un reclamo fundado que la habilita), resultados
 * curriculares publicados con su plazo vencido y sin reclamos por resolver, y un `UPDATE`
 * condicional sobre `version`. El estado sale de la suma contra el mínimo exacto (FR-012).
 */
class GuardarEntrevista
{
    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly ResultadosDeEtapa $resultados,
        private readonly CalculadoraDeResultados $calculadora,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @throws ValidationException en `version`, `plazo`, `bloqueo` o `criterios.*`
     */
    public function ejecutar(User $usuario, Convocatoria $convocatoria, Postulacion $postulacion, int $version, ?PuntajesDeEntrevista $puntajes, bool $noSePresento, ?int $reclamoId): Evaluacion
    {
        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($usuario, $convocatoria, $postulacion, $version, $puntajes, $noSePresento, $reclamoId): Evaluacion {
            $this->guarda->bloquear($convocatoria);
            $this->guarda->comprobarComite($usuario, $convocatoria);

            $evaluacion = $this->evaluacionApta($convocatoria, $postulacion);

            if ($this->guarda->exigirReclamoSiSeIndico($postulacion, EtapaDeResultados::Entrevista, $reclamoId) === null) {
                $this->guarda->comprobarVentana($convocatoria, EtapaDeResultados::Entrevista);
            }

            $this->guarda->comprobarBloqueoDeEntrevista($convocatoria);

            $limites = $this->resultados->limitesDeEntrevista($convocatoria);
            $puntajes = $noSePresento ? null : $puntajes;

            if (! $noSePresento && $puntajes === null) {
                throw ValidationException::withMessages(['criterios' => 'El puntaje de los cuatro criterios es obligatorio, o se marca «No se presentó».']);
            }

            if ($puntajes !== null) {
                $this->comprobarMaximos($puntajes, $limites['maximo']);
            }

            if ($evaluacion->version !== $version) {
                throw ValidationException::withMessages(['version' => GuardarEvaluacionCurricular::VERSION_CAMBIADA]);
            }

            $estado = match (true) {
                $puntajes === null => EstadoEntrevista::NoSePresento,
                $this->calculadora->entrevistaAprobada($puntajes->suma(), $limites['minimo']) => EstadoEntrevista::Aprobada,
                default => EstadoEntrevista::Desaprobada,
            };

            $antes = $evaluacion->only(array_map(fn (CriterioEntrevista $criterio): string => $criterio->columna(), CriterioEntrevista::cases()));
            $cambios = ['version' => $evaluacion->version + 1, 'estado_entrevista' => $estado->value];

            foreach (CriterioEntrevista::cases() as $criterio) {
                $cambios[$criterio->columna()] = $puntajes?->de($criterio);
            }

            $afectadas = Evaluacion::query()->whereKey($evaluacion->id)->where('version', $evaluacion->version)->update($cambios);

            if ($afectadas === 0) {
                throw ValidationException::withMessages(['version' => GuardarEvaluacionCurricular::VERSION_CAMBIADA]);
            }

            $this->auditar($evaluacion, $postulacion, $antes, $evaluacion->estado_entrevista, $estado, $puntajes, $reclamoId);

            return $evaluacion->refresh();
        });
    }

    /**
     * Solo las postulaciones enviadas de la convocatoria con la evaluación curricular apta
     * entran a la entrevista; las demás no existen para ella.
     */
    private function evaluacionApta(Convocatoria $convocatoria, Postulacion $postulacion): Evaluacion
    {
        $vigente = Postulacion::query()->useWritePdo()->where('convocatoria_id', $convocatoria->id)->whereKey($postulacion->id)->firstOrFail();
        abort_unless($vigente->estado === EstadoPostulacion::Enviada, 404);

        $evaluacion = Evaluacion::query()->useWritePdo()->where('postulacion_id', $vigente->id)->first();
        abort_unless($evaluacion !== null && $evaluacion->estado_curricular === EstadoCurricular::Apta, 404);

        return $evaluacion;
    }

    /**
     * @throws ValidationException en `criterios.*` si un puntaje pasa del máximo de su criterio
     */
    private function comprobarMaximos(PuntajesDeEntrevista $puntajes, int $maximoEntrevista): void
    {
        $maximos = $this->calculadora->maximosDeCriterio($maximoEntrevista);

        foreach (CriterioEntrevista::cases() as $criterio) {
            if ($puntajes->de($criterio) > $maximos[$criterio->value]) {
                throw ValidationException::withMessages(["criterios.{$criterio->value}" => 'No puede pasar de '.PuntajesDeEntrevista::formatear($maximos[$criterio->value]).' puntos.']);
            }
        }
    }

    /**
     * Una fila por criterio que cambió, con el valor anterior y el nuevo; «No se presentó» y
     * cualquier cambio de estado sin puntajes se audita aparte.
     *
     * @param  array<string, mixed>  $antes  columnas de los puntajes antes de escribir
     */
    private function auditar(Evaluacion $evaluacion, Postulacion $postulacion, array $antes, EstadoEntrevista $estadoAntes, EstadoEntrevista $estado, ?PuntajesDeEntrevista $puntajes, ?int $reclamoId): void
    {
        $base = ['codigo' => $postulacion->codigo, 'reclamo_id' => $reclamoId];
        $registrados = 0;

        foreach (CriterioEntrevista::cases() as $criterio) {
            $anterior = $antes[$criterio->columna()] ?? null;
            $nuevo = $puntajes?->de($criterio);

            if ($anterior === $nuevo) {
                continue;
            }

            $registrados++;
            $this->auditor->registrar('evaluacion.entrevista_registrada', $evaluacion, [
                ...$base,
                'criterio' => $criterio->value,
                'antes' => $anterior,
                'despues' => $nuevo,
                'estado' => $estado->value,
            ]);
        }

        if ($registrados === 0 && $estadoAntes !== $estado) {
            $this->auditor->registrar('evaluacion.entrevista_registrada', $evaluacion, [
                ...$base,
                'criterio' => null,
                'antes' => $estadoAntes->value,
                'despues' => $estado->value,
                'estado' => $estado->value,
            ]);
        }
    }
}
