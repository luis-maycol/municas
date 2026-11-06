<?php

use App\Services\FormatoDeSoles;

test('formatea céntimos con coma para miles y punto decimal, como el SIAF', function (int $centimos, string $esperado) {
    expect(FormatoDeSoles::formatear($centimos))->toBe($esperado);
})->with([
    'miles exactos' => [290000, 'S/ 2,900.00'],
    'con céntimos' => [168050, 'S/ 1,680.50'],
    'solo céntimos' => [5, 'S/ 0.05'],
    'millones' => [119000000, 'S/ 1,190,000.00'],
]);

test('la variante corta omite «.00» solo cuando los céntimos son cero', function (int $centimos, string $esperado) {
    expect(FormatoDeSoles::formatearCorto($centimos))->toBe($esperado);
})->with([
    'sin céntimos' => [290000, 'S/ 2,900'],
    'con céntimos' => [168050, 'S/ 1,680.50'],
]);

test('convierte soles escritos con coma o punto decimal a céntimos', function (string $soles, int $esperado) {
    expect(FormatoDeSoles::aCentimos($soles))->toBe($esperado);
})->with([
    'entero' => ['1680', 168000],
    'un decimal con punto' => ['1680.5', 168050],
    'coma decimal' => ['1680,50', 168050],
    'con espacios alrededor' => [' 1680,50 ', 168050],
]);

test('rechaza montos que no son soles válidos', function (string $soles) {
    FormatoDeSoles::aCentimos($soles);
})->throws(InvalidArgumentException::class)->with([
    'negativo' => ['-5'],
    'tres decimales' => ['10.555'],
    'vacío' => [''],
    'texto' => ['abc'],
]);
