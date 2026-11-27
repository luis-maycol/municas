<?php

use App\Services\DiasHabiles;
use Carbon\CarbonImmutable;

// Rojo esperado hasta T310: el servicio DiasHabiles (FR-009, R-81).

/**
 * Instante en UTC, como se guarda en la BD.
 */
function utc(string $instante): CarbonImmutable
{
    return CarbonImmutable::parse($instante, 'UTC');
}

test('cuenta de lunes a viernes en hora de Lima, con ambos días incluidos', function (string $inicio, string $fin, int $esperados) {
    expect((new DiasHabiles)->entre(utc($inicio), utc($fin)))->toBe($esperados);
})->with([
    // Lunes 30 de noviembre 08:00 de Lima a «hasta el viernes 4 a las 23:59» (sábado 00:00).
    'semana completa' => ['2026-11-30 13:00:00', '2026-12-05 05:00:00', 5],
    // Dos semanas: del lunes 30 al viernes 11 de diciembre.
    'diez días hábiles' => ['2026-11-30 13:00:00', '2026-12-12 05:00:00', 10],
    // Empieza un sábado y termina un domingo: solo cuenta la semana de en medio.
    'extremos en fin de semana' => ['2026-11-28 13:00:00', '2026-12-07 05:00:00', 5],
    // Del lunes 23 de noviembre al lunes 7 de diciembre.
    'cambio de mes' => ['2026-11-23 13:00:00', '2026-12-08 05:00:00', 11],
    // Fin ingresado 23:59 del mismo martes 1 de diciembre.
    'mismo día' => ['2026-12-01 13:00:00', '2026-12-02 05:00:00', 1],
    // Fin a las 12:00 de Lima: el último instante incluido es 11:59:59 del mismo día.
    'fin a mediodía' => ['2026-12-01 13:00:00', '2026-12-01 17:00:00', 1],
    // 22:00 del lunes 30 en Lima ya es martes en UTC: cuenta el lunes.
    'inicio de noche en Lima' => ['2026-12-01 03:00:00', '2026-12-02 05:00:00', 2],
    // El fin a las 00:00 del sábado no cuenta el sábado (un segundo antes es viernes).
    'fin justo a medianoche' => ['2026-12-04 13:00:00', '2026-12-05 05:00:00', 1],
]);

test('un fin anterior o igual al inicio da 0 días', function () {
    $dias = new DiasHabiles;

    expect($dias->entre(utc('2026-12-03 13:00:00'), utc('2026-12-01 05:00:00')))->toBe(0)
        ->and($dias->entre(utc('2026-12-03 13:00:00'), utc('2026-12-03 13:00:00')))->toBe(0);
});

test('dice cuántos días hábiles faltan para el mínimo configurado', function () {
    config(['municas.difusion_minima_dias_habiles' => 10]);
    $dias = new DiasHabiles;

    // Del lunes 30 de noviembre al martes 8 de diciembre: 7 días hábiles.
    expect($dias->entre(utc('2026-11-30 13:00:00'), utc('2026-12-09 05:00:00')))->toBe(7)
        ->and($dias->faltan(utc('2026-11-30 13:00:00'), utc('2026-12-09 05:00:00')))->toBe(3)
        ->and($dias->faltan(utc('2026-11-30 13:00:00'), utc('2026-12-12 05:00:00')))->toBe(0)
        ->and($dias->faltan(utc('2026-11-30 13:00:00'), utc('2026-12-19 05:00:00')))->toBe(0);
});
