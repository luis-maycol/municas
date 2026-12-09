<?php

use App\Enums\CondicionFinal;
use App\Services\CalculadoraDeResultados;
use App\Services\ConfiguracionDeCalculo;
use App\Services\EntradaDeCalculo;
use App\Services\ResultadoDeCalculo;

// Rojo esperado hasta T477: CalculadoraDeResultados y sus objetos de valor (R-102, SC-003).
// Todo en centésimas enteras: 45,00 puntos = 4500. Los casos están hechos a mano.

/**
 * Configuración de la convocatoria: pesos en porcentaje, máximos y mínimo en centésimas.
 *
 * @param  array<int, int>  $plazas  plazas por puesto
 */
function configuracionDeCalculo(
    int $pesoCurricular = 40,
    int $pesoEntrevista = 60,
    int $maximoCurricular = 10000,
    int $maximoEntrevista = 5000,
    int $minimoEntrevista = 3000,
    bool $discapacidadActiva = true,
    bool $ffaaActiva = true,
    array $plazas = [1 => 1],
): ConfiguracionDeCalculo {
    return new ConfiguracionDeCalculo(
        pesoCurricular: $pesoCurricular,
        pesoEntrevista: $pesoEntrevista,
        maximoCurricular: $maximoCurricular,
        maximoEntrevista: $maximoEntrevista,
        minimoEntrevista: $minimoEntrevista,
        discapacidadActiva: $discapacidadActiva,
        ffaaActiva: $ffaaActiva,
        plazasPorPuesto: $plazas,
    );
}

function entradaDeCalculo(
    int $id,
    ?int $entrevista,
    int $puesto = 1,
    bool $apta = true,
    bool $noSePresento = false,
    bool $discapacidad = false,
    bool $ffaa = false,
    ?int $prioridad = null,
): EntradaDeCalculo {
    return new EntradaDeCalculo(
        postulacionId: $id,
        puestoId: $puesto,
        apta: $apta,
        entrevista: $entrevista,
        noSePresento: $noSePresento,
        discapacidadAceptada: $discapacidad,
        ffaaAceptada: $ffaa,
        prioridadDesempate: $prioridad,
    );
}

/**
 * @param  list<EntradaDeCalculo>  $entradas
 */
function resultadoDe(ConfiguracionDeCalculo $configuracion, array $entradas, int $id): ResultadoDeCalculo
{
    return (new CalculadoraDeResultados)->calcular($configuracion, $entradas)->resultado($id);
}

test('los máximos de criterio suman exactamente el máximo de la entrevista y el último se lleva el residuo', function (int $maximo, array $esperados) {
    $maximos = (new CalculadoraDeResultados)->maximosDeCriterio($maximo);

    expect(array_values($maximos))->toBe($esperados)
        ->and(array_sum($maximos))->toBe($maximo)
        ->and(array_keys($maximos))->toBe(['experiencia', 'conocimiento', 'cultura', 'razonamiento']);
})->with([
    'sin residuo' => [5000, [1250, 1250, 1250, 1250]],
    'con residuo de 1' => [5001, [1250, 1250, 1250, 1251]],
    'con residuo de 3' => [5003, [1250, 1250, 1250, 1253]],
]);

test('caso 1: pesos 40/60, tres aptos con 45, 40 y 31 dan 94,00, 88,00 y 77,20 y se ordenan por mérito', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(), [
        entradaDeCalculo(10, 3100),
        entradaDeCalculo(11, 4500),
        entradaDeCalculo(12, 4000),
    ]);

    expect($resultado->resultado(11)->total)->toBe(9400)
        ->and($resultado->resultado(12)->total)->toBe(8800)
        ->and($resultado->resultado(10)->total)->toBe(7720)
        ->and($resultado->resultado(11)->final)->toBe(9400)
        ->and($resultado->resultado(11)->ordenMerito)->toBe(1)
        ->and($resultado->resultado(12)->ordenMerito)->toBe(2)
        ->and($resultado->resultado(10)->ordenMerito)->toBe(3)
        ->and($resultado->resultado(11)->condicion)->toBe(CondicionFinal::Ganador)
        ->and($resultado->resultado(12)->condicion)->toBe(CondicionFinal::Accesitario)
        ->and($resultado->resultado(10)->condicion)->toBe(CondicionFinal::AprobadoNoSeleccionado)
        ->and($resultado->empates)->toBe([])
        ->and($resultado->desiertos)->toBe([]);
});

test('un apto obtiene el máximo curricular y el aporte curricular es exactamente su peso', function () {
    $resultado = resultadoDe(configuracionDeCalculo(), [entradaDeCalculo(1, 3100)], 1);

    expect($resultado->curricular)->toBe(10000)
        ->and($resultado->entrevista)->toBe(3100);
});

test('caso 2: la bonificación por discapacidad sobre 77,20 suma 11,58 y supera al 88,00', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(), [
        entradaDeCalculo(10, 3100, discapacidad: true),
        entradaDeCalculo(12, 4000),
    ]);

    expect($resultado->resultado(10)->bonificaciones)->toBe(['discapacidad' => 1158])
        ->and($resultado->resultado(10)->final)->toBe(8878)
        ->and($resultado->resultado(10)->ordenMerito)->toBe(1)
        ->and($resultado->resultado(10)->condicion)->toBe(CondicionFinal::Ganador)
        ->and($resultado->resultado(12)->condicion)->toBe(CondicionFinal::Accesitario);
});

test('caso 3: las dos bonificaciones sobre 80,00 suman 12,00 y 8,00 y dan 100,00', function () {
    $configuracion = configuracionDeCalculo(pesoCurricular: 50, pesoEntrevista: 50, maximoEntrevista: 10000);
    $resultado = resultadoDe($configuracion, [entradaDeCalculo(1, 6000, discapacidad: true, ffaa: true)], 1);

    expect($resultado->total)->toBe(8000)
        ->and($resultado->bonificaciones)->toBe(['discapacidad' => 1200, 'ffaa' => 800])
        ->and($resultado->final)->toBe(10000);
});

test('caso 4: una bonificación no aceptada, o aceptada pero no activa en la convocatoria, no suma', function () {
    $noAceptada = resultadoDe(configuracionDeCalculo(), [entradaDeCalculo(1, 3100)], 1);
    $noActiva = resultadoDe(configuracionDeCalculo(discapacidadActiva: false, ffaaActiva: false), [
        entradaDeCalculo(1, 3100, discapacidad: true, ffaa: true),
    ], 1);

    expect($noAceptada->bonificaciones)->toBe([])
        ->and($noAceptada->final)->toBe(7720)
        ->and($noActiva->bonificaciones)->toBe([])
        ->and($noActiva->final)->toBe(7720);
});

test('caso 5: el redondeo es medio hacia arriba y una sola vez al final (66,665 → 66,67)', function () {
    $configuracion = configuracionDeCalculo(pesoCurricular: 50, pesoEntrevista: 50, maximoEntrevista: 10000);

    expect(resultadoDe($configuracion, [entradaDeCalculo(1, 3333)], 1)->total)->toBe(6667)
        ->and(resultadoDe($configuracion, [entradaDeCalculo(1, 3332)], 1)->total)->toBe(6666);
});

test('caso 6: la entrevista aprueba con el mínimo exacto y desaprueba una centésima por debajo', function () {
    $calculadora = new CalculadoraDeResultados;
    $resultado = $calculadora->calcular(configuracionDeCalculo(), [
        entradaDeCalculo(1, 3000),
        entradaDeCalculo(2, 2999),
    ]);

    expect($calculadora->entrevistaAprobada(3000, 3000))->toBeTrue()
        ->and($calculadora->entrevistaAprobada(2999, 3000))->toBeFalse()
        ->and($resultado->resultado(1)->condicion)->toBe(CondicionFinal::Ganador)
        ->and($resultado->resultado(2)->condicion)->toBe(CondicionFinal::Desaprobado)
        ->and($resultado->resultado(2)->ordenMerito)->toBeNull()
        ->and($resultado->resultado(2)->total)->toBeNull()
        ->and($resultado->resultado(2)->final)->toBeNull();
});

test('quien no se presentó y quien no es apto figuran con su condición y sin orden de mérito', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(), [
        entradaDeCalculo(1, 4000),
        entradaDeCalculo(2, null, noSePresento: true),
        entradaDeCalculo(3, null, apta: false),
    ]);

    expect($resultado->resultado(2)->condicion)->toBe(CondicionFinal::NoSePresento)
        ->and($resultado->resultado(2)->ordenMerito)->toBeNull()
        ->and($resultado->resultado(3)->condicion)->toBe(CondicionFinal::NoApto)
        ->and($resultado->resultado(3)->curricular)->toBeNull()
        ->and($resultado->resultado(3)->ordenMerito)->toBeNull();
});

test('caso 7a: con el mismo puntaje final, gana quien tuvo más puntaje en la entrevista', function () {
    $configuracion = configuracionDeCalculo(pesoCurricular: 50, pesoEntrevista: 50, maximoEntrevista: 10000);
    // B: 45,46 en la entrevista y 10 % de licenciado = 80,00; A: 60,00 sin bonificación = 80,00.
    $resultado = (new CalculadoraDeResultados)->calcular($configuracion, [
        entradaDeCalculo(2, 4546, ffaa: true),
        entradaDeCalculo(1, 6000),
    ]);

    expect($resultado->resultado(1)->final)->toBe(8000)
        ->and($resultado->resultado(2)->final)->toBe(8000)
        ->and($resultado->resultado(1)->ordenMerito)->toBe(1)
        ->and($resultado->resultado(2)->ordenMerito)->toBe(2)
        ->and($resultado->empates)->toBe([]);
});

test('caso 7b: un empate persistente que el comité resolvió con una prioridad queda ordenado y sin señalar', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(), [
        entradaDeCalculo(1, 4000, prioridad: 2),
        entradaDeCalculo(2, 4000, prioridad: 1),
    ]);

    expect($resultado->resultado(2)->ordenMerito)->toBe(1)
        ->and($resultado->resultado(1)->ordenMerito)->toBe(2)
        ->and($resultado->empates)->toBe([]);
});

test('caso 7c: un empate persistente sin prioridad se señala, con orden estable por postulación', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(plazas: [1 => 1]), [
        entradaDeCalculo(8, 4000),
        entradaDeCalculo(7, 4000),
    ]);

    expect($resultado->empates)->toBe([['puesto_id' => 1, 'postulaciones' => [7, 8], 'cruza_limite' => true]])
        ->and($resultado->resultado(7)->ordenMerito)->toBe(1)
        ->and($resultado->resultado(8)->ordenMerito)->toBe(2)
        ->and($resultado->resultado(7)->empatado)->toBeTrue()
        ->and($resultado->resultado(8)->empatado)->toBeTrue();
});

test('caso 7d: un empate sin resolver que no toca el límite de ganadores ni de accesitarios no cruza el límite', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(plazas: [1 => 1]), [
        entradaDeCalculo(1, 5000),
        entradaDeCalculo(2, 4500),
        entradaDeCalculo(3, 4000),
        entradaDeCalculo(4, 4000),
    ]);

    expect($resultado->empates)->toBe([['puesto_id' => 1, 'postulaciones' => [3, 4], 'cruza_limite' => false]]);
});

test('caso 8: con dos plazas y tres aprobados hay dos ganadores y un accesitario', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(plazas: [1 => 2]), [
        entradaDeCalculo(1, 5000),
        entradaDeCalculo(2, 4500),
        entradaDeCalculo(3, 4000),
    ]);

    expect($resultado->resultado(1)->condicion)->toBe(CondicionFinal::Ganador)
        ->and($resultado->resultado(2)->condicion)->toBe(CondicionFinal::Ganador)
        ->and($resultado->resultado(3)->condicion)->toBe(CondicionFinal::Accesitario);
});

test('caso 8b: los accesitarios llegan hasta tantos como plazas y el resto queda aprobado no seleccionado', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(plazas: [1 => 1]), [
        entradaDeCalculo(1, 5000),
        entradaDeCalculo(2, 4500),
        entradaDeCalculo(3, 4000),
        entradaDeCalculo(4, 3500),
    ]);

    expect(collect([1, 2, 3, 4])->map(fn (int $id): CondicionFinal => $resultado->resultado($id)->condicion)->all())
        ->toBe([CondicionFinal::Ganador, CondicionFinal::Accesitario, CondicionFinal::AprobadoNoSeleccionado, CondicionFinal::AprobadoNoSeleccionado]);
});

test('caso 8c: un puesto sin aprobados es desierto y no afecta al puesto que sí tiene ganador', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(plazas: [1 => 1, 2 => 1]), [
        entradaDeCalculo(1, 4000, puesto: 1),
        entradaDeCalculo(2, 1000, puesto: 2),
        entradaDeCalculo(3, null, puesto: 2, apta: false),
    ]);

    expect($resultado->desiertos)->toBe([2])
        ->and($resultado->resultado(1)->condicion)->toBe(CondicionFinal::Ganador)
        ->and($resultado->resultado(2)->condicion)->toBe(CondicionFinal::Desaprobado);
});

test('un puesto sin ninguna postulación evaluada también es desierto', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(plazas: [1 => 1, 2 => 2]), [
        entradaDeCalculo(1, 4000, puesto: 1),
    ]);

    expect($resultado->desiertos)->toBe([2]);
});

test('cada puesto se ordena por separado', function () {
    $resultado = (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(plazas: [1 => 1, 2 => 1]), [
        entradaDeCalculo(1, 4000, puesto: 1),
        entradaDeCalculo(2, 5000, puesto: 2),
    ]);

    expect($resultado->resultado(1)->ordenMerito)->toBe(1)
        ->and($resultado->resultado(2)->ordenMerito)->toBe(1);
});

test('es determinista: las mismas entradas en otro orden dan los mismos resultados', function () {
    $entradas = [
        entradaDeCalculo(1, 4000),
        entradaDeCalculo(2, 4500, discapacidad: true),
        entradaDeCalculo(3, 4000),
        entradaDeCalculo(4, null, apta: false),
    ];
    $calculadora = new CalculadoraDeResultados;

    expect($calculadora->calcular(configuracionDeCalculo(), $entradas))
        ->toEqual($calculadora->calcular(configuracionDeCalculo(), array_reverse($entradas)));
});

test('un apto con la entrevista sin registrar no se puede calcular', function () {
    (new CalculadoraDeResultados)->calcular(configuracionDeCalculo(), [entradaDeCalculo(1, null)]);
})->throws(LogicException::class);

test('la calculadora es pura: no depende de la base de datos, del reloj ni de la configuración', function () {
    $codigo = (string) file_get_contents((new ReflectionClass(CalculadoraDeResultados::class))->getFileName());

    foreach (['DB::', 'config(', 'now(', 'Carbon', 'Cache::', 'Storage::', 'Eloquent'] as $prohibido) {
        expect($codigo)->not->toContain($prohibido);
    }
});
