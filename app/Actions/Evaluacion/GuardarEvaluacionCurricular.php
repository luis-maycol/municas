<?php

namespace App\Actions\Evaluacion;

use App\Actions\Postulaciones\ConfirmarPostulacion;
use App\Enums\EstadoCurricular;
use App\Enums\EstadoPostulacion;
use App\Enums\EtapaDeResultados;
use App\Enums\TipoBonificacion;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use App\Models\VersionPostulacion;
use App\Services\Auditor;
use Illuminate\Validation\ValidationException;

/**
 * Guarda las marcas por requisito y la decisión de las bonificaciones de una postulación
 * (FR-005, FR-007, FR-008, R-99, R-100). Todo ocurre dentro del candado de `procesos_seleccion`:
 * primero el comité vigente y la ventana (o un reclamo fundado que la habilita), luego la
 * evaluación con la versión vigente al cierre y un `UPDATE` condicional sobre `version`. Se puede
 * guardar a medias: el estado se recalcula con lo que haya. Nada de esto toca la convocatoria
 * con `lockForUpdate()` (Regla 2).
 */
class GuardarEvaluacionCurricular
{
    public const string VERSION_CAMBIADA = 'Otro miembro del comité guardó cambios en esta evaluación mientras estaba abierta. Recargamos la ficha con lo último guardado; conviene revisarla y volver a marcar si hace falta.';

    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  list<array{requisito_id: int, cumple: bool, observacion: string|null}>  $marcas
     * @param  list<array{tipo: TipoBonificacion, aceptada: bool, observacion: string|null}>  $bonificaciones
     *
     * @throws ValidationException en `version`, `plazo` o `marcas`
     */
    public function ejecutar(User $usuario, Convocatoria $convocatoria, Postulacion $postulacion, ?int $version, array $marcas, array $bonificaciones, ?int $reclamoId): Evaluacion
    {
        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($usuario, $convocatoria, $postulacion, $version, $marcas, $bonificaciones, $reclamoId): Evaluacion {
            $this->guarda->bloquear($convocatoria);
            $this->guarda->comprobarComite($usuario, $convocatoria);

            $reclamo = $this->guarda->exigirReclamoSiSeIndico($postulacion, EtapaDeResultados::Curricular, $reclamoId);

            if ($reclamo === null) {
                $this->guarda->comprobarVentana($convocatoria, EtapaDeResultados::Curricular);
            }

            // Un reclamo de los finales solo habilita las bonificaciones: las marcas de los requisitos no se tocan.
            $soloBonificaciones = $reclamo !== null && $reclamo->publicacion->etapa !== EtapaDeResultados::Curricular;

            $vigente = $this->versionVigente($convocatoria, $postulacion);
            $evaluacion = $this->evaluacion($postulacion, $vigente);

            $this->comprobarVersion($evaluacion, $version);

            $requisitos = Requisito::query()->where('puesto_id', $vigente->puesto_id)->useWritePdo()->get()->keyBy('id');
            $decisiones = $this->bonificacionesADecidir($convocatoria, $vigente, $bonificaciones);
            $antes = $evaluacion->getAttributes();

            $this->avanzarVersion($evaluacion, $decisiones);
            $this->guardarMarcas($usuario, $postulacion, $evaluacion, $requisitos->all(), $marcas, $reclamoId, $soloBonificaciones);
            $this->auditarBonificaciones($postulacion, $antes, $decisiones, $reclamoId);

            $estado = $this->estado($convocatoria, $vigente, $evaluacion->refresh(), $requisitos->count());
            Evaluacion::query()->whereKey($evaluacion->id)->update(['estado_curricular' => $estado]);

            return $evaluacion->refresh();
        });
    }

    private function versionVigente(Convocatoria $convocatoria, Postulacion $postulacion): VersionPostulacion
    {
        $bloqueada = Postulacion::query()->useWritePdo()->where('convocatoria_id', $convocatoria->id)->whereKey($postulacion->id)->firstOrFail();

        abort_unless($bloqueada->estado === EstadoPostulacion::Enviada && $bloqueada->version_vigente_id !== null, 404);

        return VersionPostulacion::query()->useWritePdo()->findOrFail($bloqueada->version_vigente_id);
    }

    private function evaluacion(Postulacion $postulacion, VersionPostulacion $vigente): Evaluacion
    {
        $evaluacion = Evaluacion::unguarded(fn (): Evaluacion => Evaluacion::query()->useWritePdo()->createOrFirst(
            ['postulacion_id' => $postulacion->id],
            [
                'convocatoria_id' => $postulacion->convocatoria_id,
                'version_postulacion_id' => $vigente->id,
                'puesto_id' => $vigente->puesto_id,
            ],
        ));
        $nueva = $evaluacion->wasRecentlyCreated;

        // El modelo recién creado no trae los valores por defecto de la BD (`version`, estados).
        $evaluacion->refresh();
        $evaluacion->wasRecentlyCreated = $nueva;

        return $evaluacion;
    }

    /**
     * La versión que vio el miembro debe ser la actual: nula si la evaluación no existía.
     *
     * @throws ValidationException en `version`
     */
    private function comprobarVersion(Evaluacion $evaluacion, ?int $version): void
    {
        $esperada = $evaluacion->wasRecentlyCreated ? null : $evaluacion->version;

        if ($version !== $esperada) {
            throw ValidationException::withMessages(['version' => self::VERSION_CAMBIADA]);
        }
    }

    /**
     * Bonificaciones declaradas por la postulación y activas en la convocatoria; el resto se ignora.
     *
     * @param  list<array{tipo: TipoBonificacion, aceptada: bool, observacion: string|null}>  $bonificaciones
     * @return array<string, array{aceptada: bool, observacion: string|null}>
     */
    private function bonificacionesADecidir(Convocatoria $convocatoria, VersionPostulacion $vigente, array $bonificaciones): array
    {
        $decisiones = [];

        foreach ($bonificaciones as $decision) {
            if ($this->estaDeclaradaYActiva($convocatoria, $vigente, $decision['tipo'])) {
                $decisiones[$decision['tipo']->value] = [
                    'aceptada' => $decision['aceptada'],
                    'observacion' => $decision['aceptada'] ? null : $decision['observacion'],
                ];
            }
        }

        return $decisiones;
    }

    private function estaDeclaradaYActiva(Convocatoria $convocatoria, VersionPostulacion $vigente, TipoBonificacion $tipo): bool
    {
        return match ($tipo) {
            TipoBonificacion::Discapacidad => $vigente->bonificacion_discapacidad && $convocatoria->bonificacion_discapacidad,
            TipoBonificacion::Ffaa => $vigente->bonificacion_ffaa && $convocatoria->bonificacion_ffaa,
        };
    }

    /**
     * `UPDATE` condicional sobre `version` que además escribe las decisiones de bonificación.
     *
     * @param  array<string, array{aceptada: bool, observacion: string|null}>  $decisiones
     *
     * @throws ValidationException en `version` si otro la cambió
     */
    private function avanzarVersion(Evaluacion $evaluacion, array $decisiones): void
    {
        $cambios = ['version' => $evaluacion->version + 1];

        foreach ($decisiones as $tipo => $decision) {
            $columna = $tipo === TipoBonificacion::Discapacidad->value ? 'discapacidad' : 'ffaa';
            $cambios["{$columna}_aceptada"] = $decision['aceptada'];
            $cambios["{$columna}_observacion"] = $decision['observacion'];
        }

        $afectadas = Evaluacion::query()->whereKey($evaluacion->id)->where('version', $evaluacion->version)->update($cambios);

        if ($afectadas === 0) {
            throw ValidationException::withMessages(['version' => self::VERSION_CAMBIADA]);
        }
    }

    /**
     * @param  array<int, Requisito>  $requisitos  por id
     * @param  list<array{requisito_id: int, cumple: bool, observacion: string|null}>  $marcas
     *
     * @throws ValidationException en `marcas` si un requisito no es del puesto
     */
    private function guardarMarcas(User $usuario, Postulacion $postulacion, Evaluacion $evaluacion, array $requisitos, array $marcas, ?int $reclamoId, bool $soloBonificaciones): void
    {
        foreach ($marcas as $indice => $marca) {
            if (! isset($requisitos[$marca['requisito_id']])) {
                throw ValidationException::withMessages(["marcas.{$indice}.requisito_id" => 'Este requisito no es del puesto de la postulación.']);
            }

            $existente = MarcaRequisito::query()->useWritePdo()->where('evaluacion_id', $evaluacion->id)->where('requisito_id', $marca['requisito_id'])->first();
            $observacion = $marca['cumple'] ? null : $marca['observacion'];

            if ($existente !== null && $existente->cumple === $marca['cumple'] && $existente->observacion === $observacion) {
                continue;
            }

            if ($soloBonificaciones) {
                throw ValidationException::withMessages(['marcas' => 'Un reclamo sobre los resultados finales solo permite corregir las bonificaciones, no las marcas de los requisitos.']);
            }

            $antes = $existente === null ? null : ['cumple' => $existente->cumple, 'observacion' => $existente->observacion];
            $nueva = $existente ?? new MarcaRequisito;
            $nueva->forceFill([
                'evaluacion_id' => $evaluacion->id,
                'requisito_id' => $marca['requisito_id'],
                'cumple' => $marca['cumple'],
                'observacion' => $observacion,
                'marcado_por' => $usuario->id,
            ]);
            $nueva->save();

            $this->auditor->registrar('evaluacion.marca_registrada', $evaluacion, [
                'codigo' => $postulacion->codigo,
                'requisito_id' => $marca['requisito_id'],
                'reclamo_id' => $reclamoId,
                'antes' => $antes,
                'despues' => ['cumple' => $marca['cumple'], 'observacion' => $observacion],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $antes  atributos de la evaluación antes de escribir
     * @param  array<string, array{aceptada: bool, observacion: string|null}>  $decisiones
     */
    private function auditarBonificaciones(Postulacion $postulacion, array $antes, array $decisiones, ?int $reclamoId): void
    {
        foreach ($decisiones as $tipo => $decision) {
            $columna = $tipo === TipoBonificacion::Discapacidad->value ? 'discapacidad' : 'ffaa';
            $anterior = $antes["{$columna}_aceptada"] ?? null;
            $observacionAnterior = $antes["{$columna}_observacion"] ?? null;

            if ($anterior !== null && (bool) $anterior === $decision['aceptada'] && $observacionAnterior === $decision['observacion']) {
                continue;
            }

            $this->auditor->registrar('evaluacion.bonificacion_decidida', $postulacion, [
                'codigo' => $postulacion->codigo,
                'tipo' => $tipo,
                'reclamo_id' => $reclamoId,
                'antes' => $anterior === null ? null : ['aceptada' => (bool) $anterior, 'observacion' => $observacionAnterior],
                'despues' => $decision,
            ]);
        }
    }

    /**
     * FR-008: apta si todos los requisitos cumplen y toda bonificación declarada y activa está
     * decidida; no apta si alguno no cumple y todo lo demás está decidido; en curso si hay algo
     * decidido; sin evaluar si no hay nada.
     */
    private function estado(Convocatoria $convocatoria, VersionPostulacion $vigente, Evaluacion $evaluacion, int $totalRequisitos): EstadoCurricular
    {
        $marcas = MarcaRequisito::query()->where('evaluacion_id', $evaluacion->id)->useWritePdo()->pluck('cumple');
        $pendientes = array_filter(TipoBonificacion::cases(), fn (TipoBonificacion $tipo): bool => $this->estaDeclaradaYActiva($convocatoria, $vigente, $tipo)
            && match ($tipo) {
                TipoBonificacion::Discapacidad => $evaluacion->discapacidad_aceptada === null,
                TipoBonificacion::Ffaa => $evaluacion->ffaa_aceptada === null,
            });
        $decidido = $marcas->isNotEmpty() || $evaluacion->discapacidad_aceptada !== null || $evaluacion->ffaa_aceptada !== null;

        if (! $decidido) {
            return EstadoCurricular::SinEvaluar;
        }

        if ($marcas->count() < $totalRequisitos || $pendientes !== []) {
            return EstadoCurricular::EnCurso;
        }

        return $marcas->contains(false) ? EstadoCurricular::NoApta : EstadoCurricular::Apta;
    }
}
