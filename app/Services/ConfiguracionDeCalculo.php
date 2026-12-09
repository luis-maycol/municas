<?php

namespace App\Services;

/**
 * Parámetros de la convocatoria para `CalculadoraDeResultados` (R-102): pesos en porcentaje,
 * máximos y mínimo de la entrevista en centésimas, bonificaciones activas y plazas por puesto.
 */
final readonly class ConfiguracionDeCalculo
{
    /**
     * @param  array<int, int>  $plazasPorPuesto  plazas de cada puesto, por id de puesto
     */
    public function __construct(
        public int $pesoCurricular,
        public int $pesoEntrevista,
        public int $maximoCurricular,
        public int $maximoEntrevista,
        public int $minimoEntrevista,
        public bool $discapacidadActiva,
        public bool $ffaaActiva,
        public array $plazasPorPuesto,
    ) {}
}
