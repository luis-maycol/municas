<?php

namespace App\Services;

use App\Enums\CondicionFinal;
use App\Enums\CriterioEntrevista;
use LogicException;

/**
 * Cálculo puro y determinista de los resultados de una convocatoria (R-102, FR-009 a FR-019).
 * Sin dependencias: no lee la base de datos, el reloj ni la configuración, así que se prueba
 * como unidad. Todo es entero en centésimas (45,00 puntos = 4500); el puntaje total es la
 * fracción exacta `Σ obtenido × peso × 100 / máximo`, redondeada una sola vez al final, a
 * centésimas y con medio hacia arriba.
 */
class CalculadoraDeResultados
{
    /** Porcentaje de ley por discapacidad (Ley 29973), sobre el puntaje total. */
    public const int PORCENTAJE_DISCAPACIDAD = 15;

    /** Porcentaje de ley por licenciado de las Fuerzas Armadas (Ley 29248), sobre el puntaje total. */
    public const int PORCENTAJE_FFAA = 10;

    /**
     * Máximo de cada criterio de la entrevista: los tres primeros valen `intdiv(máximo, 4)` y el
     * cuarto se lleva el residuo (FR-011).
     *
     * @return array<string, int> por valor de `CriterioEntrevista`
     */
    public function maximosDeCriterio(int $maximoEntrevista): array
    {
        $criterios = CriterioEntrevista::cases();
        $base = intdiv($maximoEntrevista, count($criterios));
        $maximos = [];

        foreach ($criterios as $indice => $criterio) {
            $maximos[$criterio->value] = $indice === count($criterios) - 1
                ? $maximoEntrevista - $base * (count($criterios) - 1)
                : $base;
        }

        return $maximos;
    }

    /**
     * Aprueba con el mínimo exacto (FR-012).
     */
    public function entrevistaAprobada(int $puntaje, int $minimo): bool
    {
        return $puntaje >= $minimo;
    }

    /**
     * @param  list<EntradaDeCalculo>  $entradas
     *
     * @throws LogicException si una postulación apta que se presentó no tiene entrevista
     */
    public function calcular(ConfiguracionDeCalculo $configuracion, array $entradas): ResultadosCalculados
    {
        $porPuesto = [];

        foreach ($entradas as $entrada) {
            $porPuesto[$entrada->puestoId][] = $entrada;
        }

        $resultados = [];
        $empates = [];

        foreach ($porPuesto as $puestoId => $delPuesto) {
            [$deLosAprobados, $sinOrden] = $this->separar($configuracion, $delPuesto);

            foreach ($sinOrden as $resultado) {
                $resultados[$resultado->postulacionId] = $resultado;
            }

            [$ordenados, $empatesDelPuesto] = $this->ordenar($configuracion, $puestoId, $deLosAprobados);

            foreach ($ordenados as $resultado) {
                $resultados[$resultado->postulacionId] = $resultado;
            }

            array_push($empates, ...$empatesDelPuesto);
        }

        ksort($resultados);
        usort($empates, fn (array $a, array $b): int => [$a['puesto_id'], $a['postulaciones'][0]] <=> [$b['puesto_id'], $b['postulaciones'][0]]);

        $ids = array_unique([...array_keys($configuracion->plazasPorPuesto), ...array_keys($porPuesto)]);
        sort($ids);
        $desiertos = array_values(array_filter($ids, function (int $puestoId) use ($resultados): bool {
            foreach ($resultados as $resultado) {
                if ($resultado->puestoId === $puestoId && $resultado->condicion === CondicionFinal::Ganador) {
                    return false;
                }
            }

            return true;
        }));

        return new ResultadosCalculados($resultados, $empates, $desiertos);
    }

    /**
     * Separa a quienes entran al orden de mérito (aprobaron la entrevista) de quienes no.
     *
     * @param  list<EntradaDeCalculo>  $entradas
     * @return array{0: list<array{entrada: EntradaDeCalculo, total: int, final: int, bonificaciones: array<string, int>}>, 1: list<ResultadoDeCalculo>}
     */
    private function separar(ConfiguracionDeCalculo $configuracion, array $entradas): array
    {
        $aprobados = [];
        $sinOrden = [];

        foreach ($entradas as $entrada) {
            if (! $entrada->apta) {
                $sinOrden[] = $this->sinOrden($entrada, CondicionFinal::NoApto, null);

                continue;
            }

            if ($entrada->noSePresento) {
                $sinOrden[] = $this->sinOrden($entrada, CondicionFinal::NoSePresento, $configuracion->maximoCurricular);

                continue;
            }

            if ($entrada->entrevista === null) {
                throw new LogicException("La postulación {$entrada->postulacionId} es apta y se presentó, pero no tiene la entrevista registrada.");
            }

            if (! $this->entrevistaAprobada($entrada->entrevista, $configuracion->minimoEntrevista)) {
                $sinOrden[] = $this->sinOrden($entrada, CondicionFinal::Desaprobado, $configuracion->maximoCurricular);

                continue;
            }

            $total = $this->total($configuracion, $entrada->entrevista);
            $bonificaciones = $this->bonificaciones($configuracion, $entrada, $total);

            $aprobados[] = [
                'entrada' => $entrada,
                'total' => $total,
                'bonificaciones' => $bonificaciones,
                'final' => $total + array_sum($bonificaciones),
            ];
        }

        return [$aprobados, $sinOrden];
    }

    private function sinOrden(EntradaDeCalculo $entrada, CondicionFinal $condicion, ?int $curricular): ResultadoDeCalculo
    {
        return new ResultadoDeCalculo(
            postulacionId: $entrada->postulacionId,
            puestoId: $entrada->puestoId,
            condicion: $condicion,
            curricular: $curricular,
            entrevista: $entrada->entrevista,
            total: null,
            bonificaciones: [],
            final: null,
            ordenMerito: null,
            empatado: false,
        );
    }

    /**
     * Puntaje total en centésimas, sobre 100 puntos: un apto aporta exactamente el peso curricular
     * (FR-009) y la entrevista aporta su fracción del máximo por su peso.
     */
    private function total(ConfiguracionDeCalculo $configuracion, int $entrevista): int
    {
        $numerador = $configuracion->maximoCurricular * $configuracion->pesoCurricular * 100 * $configuracion->maximoEntrevista
            + $entrevista * $configuracion->pesoEntrevista * 100 * $configuracion->maximoCurricular;

        return $this->redondearMedioArriba($numerador, $configuracion->maximoCurricular * $configuracion->maximoEntrevista);
    }

    /**
     * @return array<string, int>
     */
    private function bonificaciones(ConfiguracionDeCalculo $configuracion, EntradaDeCalculo $entrada, int $total): array
    {
        $bonificaciones = [];

        if ($configuracion->discapacidadActiva && $entrada->discapacidadAceptada) {
            $bonificaciones['discapacidad'] = $this->redondearMedioArriba($total * self::PORCENTAJE_DISCAPACIDAD, 100);
        }

        if ($configuracion->ffaaActiva && $entrada->ffaaAceptada) {
            $bonificaciones['ffaa'] = $this->redondearMedioArriba($total * self::PORCENTAJE_FFAA, 100);
        }

        return $bonificaciones;
    }

    /**
     * Ordena a los aprobados de un puesto por puntaje final, entrevista, curricular y prioridad
     * del comité (todos descendentes salvo la prioridad), y por id para que la salida sea estable.
     *
     * @param  list<array{entrada: EntradaDeCalculo, total: int, final: int, bonificaciones: array<string, int>}>  $aprobados
     * @return array{0: list<ResultadoDeCalculo>, 1: list<array{puesto_id: int, postulaciones: list<int>, cruza_limite: bool}>}
     */
    private function ordenar(ConfiguracionDeCalculo $configuracion, int $puestoId, array $aprobados): array
    {
        $clave = fn (array $aprobado): array => [
            -$aprobado['final'],
            -(int) $aprobado['entrada']->entrevista,
            -$configuracion->maximoCurricular,
            $aprobado['entrada']->prioridadDesempate ?? PHP_INT_MAX,
        ];

        usort($aprobados, fn (array $a, array $b): int => [...$clave($a), $a['entrada']->postulacionId] <=> [...$clave($b), $b['entrada']->postulacionId]);

        $plazas = $configuracion->plazasPorPuesto[$puestoId] ?? 0;
        $resultados = [];
        $empates = [];
        $grupo = [];

        foreach ($aprobados as $indice => $aprobado) {
            $orden = $indice + 1;
            $grupo[] = ['aprobado' => $aprobado, 'orden' => $orden];
            $siguiente = $aprobados[$indice + 1] ?? null;

            if ($siguiente !== null && $clave($siguiente) === $clave($aprobado)) {
                continue;
            }

            $condiciones = array_map(fn (array $miembro): CondicionFinal => $this->condicionEnLaPosicion($miembro['orden'], $plazas), $grupo);
            $empatados = count($grupo) > 1;

            if ($empatados) {
                $empates[] = [
                    'puesto_id' => $puestoId,
                    'postulaciones' => array_map(fn (array $miembro): int => $miembro['aprobado']['entrada']->postulacionId, $grupo),
                    'cruza_limite' => count(array_unique(array_map(fn (CondicionFinal $condicion): string => $condicion->value, $condiciones))) > 1,
                ];
            }

            foreach ($grupo as $posicion => $miembro) {
                $entrada = $miembro['aprobado']['entrada'];
                $resultados[] = new ResultadoDeCalculo(
                    postulacionId: $entrada->postulacionId,
                    puestoId: $puestoId,
                    condicion: $condiciones[$posicion],
                    curricular: $configuracion->maximoCurricular,
                    entrevista: $entrada->entrevista,
                    total: $miembro['aprobado']['total'],
                    bonificaciones: $miembro['aprobado']['bonificaciones'],
                    final: $miembro['aprobado']['final'],
                    ordenMerito: $miembro['orden'],
                    empatado: $empatados,
                );
            }

            $grupo = [];
        }

        return [$resultados, $empates];
    }

    /**
     * Los N primeros son ganadores, los N siguientes accesitarios y el resto aprobados no
     * seleccionados, con N las plazas del puesto (FR-018).
     */
    private function condicionEnLaPosicion(int $orden, int $plazas): CondicionFinal
    {
        return match (true) {
            $orden <= $plazas => CondicionFinal::Ganador,
            $orden <= 2 * $plazas => CondicionFinal::Accesitario,
            default => CondicionFinal::AprobadoNoSeleccionado,
        };
    }

    /**
     * División entera con medio hacia arriba, para numeradores no negativos.
     */
    private function redondearMedioArriba(int $numerador, int $denominador): int
    {
        return intdiv(2 * $numerador + $denominador, 2 * $denominador);
    }
}
