<?php

namespace App\Actions\Evaluacion;

use App\Enums\EtapaDeResultados;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Publicacion;
use App\Models\User;
use App\Services\ArmadoDeCalculo;
use App\Services\Auditor;
use App\Services\ResultadosDeEtapa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El comité fija el orden de las postulaciones de un puesto que siguen empatadas después de la
 * entrevista y de la curricular (FR-017). Dentro del candado de `procesos_seleccion`: comité
 * vigente, finales dentro de su ventana (o un reclamo fundado que la habilita), todas las
 * entrevistas registradas y, con la calculadora sin prioridades, que el grupo recibido sea
 * exactamente un grupo realmente empatado. Escribe la prioridad 1..n y la justificación en cada
 * evaluación y audita el orden por códigos (nunca la justificación, que es texto libre).
 */
class FijarDesempate
{
    public const string NO_EMPATADAS = 'Solo se puede desempatar a postulaciones que siguen empatadas en el mismo puesto.';

    public const string YA_PUBLICADO = 'Los resultados finales ya se publicaron: corregir el orden exige un reclamo fundado.';

    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly ResultadosDeEtapa $resultados,
        private readonly ArmadoDeCalculo $armado,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  list<int>  $orden  ids de las postulaciones empatadas, en el orden elegido
     *
     * @throws ValidationException con el motivo en `orden`, `plazo` o `bloqueo`
     */
    public function ejecutar(User $usuario, Convocatoria $convocatoria, int $puestoId, array $orden, string $justificacion, ?int $reclamoId): void
    {
        DB::transaction(function () use ($usuario, $convocatoria, $puestoId, $orden, $justificacion, $reclamoId): void {
            $this->guarda->bloquear($convocatoria);
            $this->guarda->comprobarComite($usuario, $convocatoria);

            $evaluaciones = Evaluacion::query()
                ->where('convocatoria_id', $convocatoria->id)
                ->whereIn('postulacion_id', $orden)
                ->with('postulacion')
                ->useWritePdo()
                ->get()
                ->keyBy('postulacion_id');

            if (count(array_unique($orden)) !== count($orden) || $evaluaciones->count() !== count($orden)) {
                throw ValidationException::withMessages(['orden' => self::NO_EMPATADAS]);
            }

            $habilitado = $this->reclamoHabilita($evaluaciones->all(), $reclamoId);

            if (! $habilitado) {
                $this->guarda->comprobarVentana($convocatoria, EtapaDeResultados::Finales);

                if (Publicacion::query()->where('convocatoria_id', $convocatoria->id)->where('etapa', EtapaDeResultados::Finales)->useWritePdo()->exists()) {
                    throw ValidationException::withMessages(['plazo' => self::YA_PUBLICADO]);
                }
            }

            $avance = $this->resultados->completa($convocatoria, EtapaDeResultados::Finales);

            if (! $avance->completa()) {
                throw ValidationException::withMessages(['bloqueo' => $avance->total === 0 ? GenerarActa::SIN_APTAS : $avance->mensajeDeFaltantes()]);
            }

            $this->comprobarEmpate($convocatoria, $puestoId, $orden);

            foreach ($orden as $indice => $postulacionId) {
                $evaluacion = $evaluaciones->get($postulacionId);
                abort_if($evaluacion === null, 404);

                Evaluacion::query()->whereKey($evaluacion->id)->update([
                    'prioridad_desempate' => $indice + 1,
                    'justificacion_desempate' => $justificacion,
                    'version' => $evaluacion->version + 1,
                ]);
            }

            $this->auditor->registrar('evaluacion.desempate_fijado', $evaluaciones->first(), [
                'puesto_id' => $puestoId,
                'orden' => array_map(fn (int $postulacionId): string => $evaluaciones->get($postulacionId)?->postulacion->codigo ?? '', $orden),
                'reclamo_id' => $reclamoId,
            ]);
        });
    }

    /**
     * El reclamo fundado de alguna de las postulaciones del grupo habilita el cambio fuera de la
     * ventana; un `reclamo_id` que no sirve para ninguna responde 422.
     *
     * @param  array<int, Evaluacion>  $evaluaciones
     *
     * @throws ValidationException en `reclamo_id`
     */
    private function reclamoHabilita(array $evaluaciones, ?int $reclamoId): bool
    {
        if ($reclamoId === null) {
            return false;
        }

        foreach ($evaluaciones as $evaluacion) {
            if ($this->guarda->reclamoQueHabilita($evaluacion->postulacion, EtapaDeResultados::Finales, $reclamoId) !== null) {
                return true;
            }
        }

        throw ValidationException::withMessages(['reclamo_id' => 'Este reclamo no permite corregir este desempate: debe estar fundado, ser de una de estas postulaciones y no tener una publicación posterior.']);
    }

    /**
     * El grupo recibido es uno de los empates que devuelve la calculadora sin prioridades.
     *
     * @param  list<int>  $orden
     *
     * @throws ValidationException
     */
    private function comprobarEmpate(Convocatoria $convocatoria, int $puestoId, array $orden): void
    {
        $pedido = $orden;
        sort($pedido);

        foreach ($this->armado->calcular($convocatoria, conPrioridades: false)->empates as $empate) {
            $grupo = $empate['postulaciones'];
            sort($grupo);

            if ($empate['puesto_id'] === $puestoId && $grupo === $pedido) {
                return;
            }
        }

        throw ValidationException::withMessages(['orden' => self::NO_EMPATADAS]);
    }
}
