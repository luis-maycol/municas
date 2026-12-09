<?php

namespace App\Services;

use App\Enums\EstadoCurricular;
use App\Enums\EstadoPostulacion;
use App\Enums\EtapaDeResultados;
use App\Enums\TipoEtapaEvaluacion;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Models\Requisito;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use LogicException;

/**
 * Instantánea de los resultados de una etapa, su huella y su avance (R-103). La instantánea es
 * lo que se congela en el acta y se publica: por puesto, en el orden de los puestos, las
 * postulaciones enviadas ordenadas por código, con nombres y DNI parcial de la copia de
 * identidad de su versión vigente, el resultado, las marcas con su observación y la decisión de
 * las bonificaciones, más el comité vigente. Un acta es vigente mientras su huella coincide con
 * la de los resultados actuales (FR-022). Todo se lee del Primary.
 *
 * La instantánea es de la etapa curricular y de los finales (lo que devuelve la calculadora, más
 * la justificación de cada desempate); la de la entrevista llega con su historia. El avance de
 * los finales es el de la entrevista: todas las aptas registradas.
 */
class ResultadosDeEtapa
{
    public function __construct(private readonly ArmadoDeCalculo $armado) {}

    /**
     * @return array<string, mixed>
     */
    public function instantanea(Convocatoria $convocatoria, EtapaDeResultados $etapa): array
    {
        $this->exigirDisponible($etapa);

        $postulaciones = $this->postulaciones($convocatoria)->groupBy('puesto_vigente_id');
        $calculo = $etapa === EtapaDeResultados::Finales ? $this->armado->calcular($convocatoria) : null;
        $configuracion = $calculo === null ? null : $this->armado->configuracion($convocatoria);

        return [
            'etapa' => $etapa->value,
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo],
            'comite' => $this->comite($convocatoria),
            // Los pesos van en el acta: lo que se firmó se calculó con ellos y entran en la huella.
            ...($configuracion === null ? [] : ['pesos' => ['curricular' => $configuracion->pesoCurricular, 'entrevista' => $configuracion->pesoEntrevista]]),
            'puestos' => $convocatoria->puestos()->useWritePdo()->get()->map(fn (Puesto $puesto): array => [
                'id' => $puesto->id,
                'cargo' => $puesto->cargo,
                'plazas' => $puesto->plazas,
                ...($calculo === null
                    ? ['resultados' => $this->resultadosDelPuesto($puesto, array_values($postulaciones->get($puesto->id, collect())->all()))]
                    : ['desierto' => in_array($puesto->id, $calculo->desiertos, true), 'resultados' => $this->resultadosFinales(array_values($postulaciones->get($puesto->id, collect())->all()), $calculo)]),
            ])->values()->all(),
        ];
    }

    /**
     * SHA-256 de la serialización canónica: claves de los mapas ordenadas en todos los niveles,
     * listas en su orden, Unicode y barras sin escapar. Rechaza decimales (no tienen una
     * representación estable).
     *
     * @param  array<string, mixed>  $instantanea
     */
    public function huella(array $instantanea): string
    {
        return hash('sha256', (string) json_encode($this->canonica($instantanea), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * Máximo y mínimo aprobatorio de la entrevista de la convocatoria, en centésimas (FR-011).
     *
     * @return array{maximo: int, minimo: int}
     */
    public function limitesDeEntrevista(Convocatoria $convocatoria): array
    {
        $entrevista = $convocatoria->etapasEvaluacion()->where('tipo', TipoEtapaEvaluacion::Entrevista)->useWritePdo()->firstOrFail();

        return [
            'maximo' => PuntajesDeEntrevista::desdeDecimal((string) $entrevista->puntaje_maximo),
            'minimo' => PuntajesDeEntrevista::desdeDecimal((string) $entrevista->puntaje_minimo),
        ];
    }

    /**
     * Avance de la etapa: en la curricular cuentan todas las postulaciones enviadas; en la
     * entrevista, solo las aptas, y está registrada cuando ya no está pendiente (FR-014).
     */
    public function completa(Convocatoria $convocatoria, EtapaDeResultados $etapa): AvanceDeEtapa
    {
        $esEntrevista = $etapa !== EtapaDeResultados::Curricular;
        $totales = [];
        $evaluadasPor = [];

        foreach ($this->postulaciones($convocatoria) as $postulacion) {
            $evaluacion = $postulacion->evaluacion;

            if ($esEntrevista && ($evaluacion === null || $evaluacion->estado_curricular !== EstadoCurricular::Apta)) {
                continue;
            }

            $puestoId = (int) $postulacion->puesto_vigente_id;
            $totales[$puestoId] = ($totales[$puestoId] ?? 0) + 1;

            $evaluada = $evaluacion !== null && ($esEntrevista
                ? $evaluacion->estado_entrevista->estaRegistrada()
                : $evaluacion->estado_curricular->estaEvaluada());

            if ($evaluada) {
                $evaluadasPor[$puestoId] = ($evaluadasPor[$puestoId] ?? 0) + 1;
            }
        }

        $porPuesto = [];

        foreach ($convocatoria->puestos()->useWritePdo()->get() as $puesto) {
            $porPuesto[$puesto->id] = [
                'cargo' => $puesto->cargo,
                'total' => $totales[$puesto->id] ?? 0,
                'evaluadas' => $evaluadasPor[$puesto->id] ?? 0,
            ];
        }

        return new AvanceDeEtapa(array_sum($totales), array_sum($evaluadasPor), $porPuesto);
    }

    /**
     * La última acta de la etapa, si su huella es la de los resultados actuales.
     */
    public function actaVigente(Convocatoria $convocatoria, EtapaDeResultados $etapa): ?Acta
    {
        $ultima = Acta::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('etapa', $etapa)
            ->orderByDesc('numero')
            ->useWritePdo()
            ->first();

        if ($ultima === null || ($etapa === EtapaDeResultados::Finales && ! $this->completa($convocatoria, $etapa)->completa())) {
            return null;
        }

        return hash_equals($ultima->huella_resultados, $this->huella($this->instantanea($convocatoria, $etapa))) ? $ultima : null;
    }

    private function exigirDisponible(EtapaDeResultados $etapa): void
    {
        if ($etapa === EtapaDeResultados::Entrevista) {
            throw new LogicException("Los resultados de la etapa {$etapa->value} todavía no están disponibles.");
        }
    }

    /**
     * Postulaciones enviadas de la convocatoria (las retiradas y los borradores no entran), con lo
     * que hace falta para armar su resultado.
     *
     * @return Collection<int, Postulacion>
     */
    private function postulaciones(Convocatoria $convocatoria): Collection
    {
        return Postulacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoPostulacion::Enviada)
            ->with(['versionVigente', 'evaluacion.marcas'])
            ->orderBy('codigo')
            ->useWritePdo()
            ->get();
    }

    /**
     * @param  list<Postulacion>  $postulaciones
     * @return list<array<string, mixed>>
     */
    private function resultadosDelPuesto(Puesto $puesto, array $postulaciones): array
    {
        $requisitos = $puesto->requisitos()->useWritePdo()->orderBy('orden')->orderBy('id')->get();

        return array_map(function (Postulacion $postulacion) use ($requisitos): array {
            $identidad = (array) data_get($postulacion->versionVigente?->contenido, 'identidad', []);
            $evaluacion = $postulacion->evaluacion;

            return [
                'postulacion_id' => $postulacion->id,
                'codigo' => $postulacion->codigo,
                'nombres' => (string) ($identidad['nombres'] ?? ''),
                'dni_parcial' => '****'.substr((string) ($identidad['dni'] ?? ''), -4),
                'resultado' => ($evaluacion === null ? EstadoCurricular::SinEvaluar : $evaluacion->estado_curricular)->value,
                'requisitos' => $requisitos->map(fn (Requisito $requisito): array => $this->requisito($requisito, $evaluacion))->values()->all(),
                'bonificaciones' => $this->bonificaciones($evaluacion),
            ];
        }, $postulaciones);
    }

    /**
     * Resultado de cada postulación de los finales, con las que tienen orden de mérito primero y
     * las demás por código. Todo en centésimas enteras; las bonificaciones, por tipo, solo las
     * aplicadas. La justificación del desempate va solo si el comité fijó una prioridad.
     *
     * @param  list<Postulacion>  $postulaciones
     * @return list<array<string, mixed>>
     */
    private function resultadosFinales(array $postulaciones, ResultadosCalculados $calculo): array
    {
        $filas = array_map(function (Postulacion $postulacion) use ($calculo): array {
            $identidad = (array) data_get($postulacion->versionVigente?->contenido, 'identidad', []);
            $resultado = $calculo->resultado($postulacion->id);
            $evaluacion = $postulacion->evaluacion;
            $prioridad = $evaluacion?->prioridad_desempate;

            return [
                'postulacion_id' => $postulacion->id,
                'codigo' => $postulacion->codigo,
                'nombres' => (string) ($identidad['nombres'] ?? ''),
                'dni_parcial' => '****'.substr((string) ($identidad['dni'] ?? ''), -4),
                'resultado' => $resultado->condicion->value,
                'orden_merito' => $resultado->ordenMerito,
                'curricular' => $resultado->curricular,
                'entrevista' => $resultado->entrevista,
                'total' => $resultado->total,
                'bonificaciones' => $resultado->bonificaciones,
                'final' => $resultado->final,
                'empatado' => $resultado->empatado,
                'prioridad_desempate' => $prioridad,
                'justificacion_desempate' => $prioridad === null ? null : $evaluacion->justificacion_desempate,
            ];
        }, $postulaciones);

        usort($filas, fn (array $a, array $b): int => [$a['orden_merito'] ?? PHP_INT_MAX, $a['codigo']] <=> [$b['orden_merito'] ?? PHP_INT_MAX, $b['codigo']]);

        return $filas;
    }

    /**
     * @return array<string, mixed>
     */
    private function requisito(Requisito $requisito, ?Evaluacion $evaluacion): array
    {
        $marca = $evaluacion?->marcas->first(fn (MarcaRequisito $marca): bool => $marca->requisito_id === $requisito->id);

        return [
            'requisito_id' => $requisito->id,
            'grupo' => $requisito->grupo->value,
            'texto' => $requisito->descripcion,
            'cumple' => $marca?->cumple,
            'observacion' => $marca?->observacion,
        ];
    }

    /**
     * Decisión de cada bonificación ya decidida, en el orden discapacidad y FF. AA.
     *
     * @return list<array{tipo: string, aceptada: bool, observacion: string|null}>
     */
    private function bonificaciones(?Evaluacion $evaluacion): array
    {
        if ($evaluacion === null) {
            return [];
        }

        $decisiones = [];

        if ($evaluacion->discapacidad_aceptada !== null) {
            $decisiones[] = ['tipo' => 'discapacidad', 'aceptada' => $evaluacion->discapacidad_aceptada, 'observacion' => $evaluacion->discapacidad_observacion];
        }

        if ($evaluacion->ffaa_aceptada !== null) {
            $decisiones[] = ['tipo' => 'ffaa', 'aceptada' => $evaluacion->ffaa_aceptada, 'observacion' => $evaluacion->ffaa_observacion];
        }

        return $decisiones;
    }

    /**
     * Miembros vigentes del comité para el bloque de firmas.
     *
     * @return list<array{nombre: string, cargo: string, resolucion_numero: string, resolucion_fecha: string}>
     */
    private function comite(Convocatoria $convocatoria): array
    {
        $comite = [];

        foreach ($convocatoria->miembrosComite()->with('usuario')->whereNull('reemplazado_en')->orderBy('id')->useWritePdo()->get() as $miembro) {
            $comite[] = [
                'nombre' => $miembro->usuario->name,
                'cargo' => $miembro->cargo->value,
                'resolucion_numero' => $miembro->resolucion_numero,
                'resolucion_fecha' => $miembro->resolucion_fecha->format('Y-m-d'),
            ];
        }

        return $comite;
    }

    private function canonica(mixed $valor): mixed
    {
        if (is_float($valor)) {
            throw new InvalidArgumentException('Un decimal no tiene una representación estable en la huella.');
        }

        if (! is_array($valor)) {
            return $valor;
        }

        $normalizado = array_map(fn (mixed $elemento): mixed => $this->canonica($elemento), $valor);

        if (! array_is_list($normalizado)) {
            ksort($normalizado, SORT_STRING);
        }

        return $normalizado;
    }
}
