<?php

use App\Rules\SlugMunicipalidad;
use Illuminate\Support\Facades\Validator;

function slugEsValido(mixed $valor): bool
{
    return Validator::make(['slug' => $valor], ['slug' => [new SlugMunicipalidad]])->passes();
}

test('acepta minúsculas, números y guiones de 3 a 40 caracteres', function (string $slug) {
    expect(slugEsValido($slug))->toBeTrue();
})->with(['lima', 'san-isidro', 'muni-123', 'abc', str_repeat('a', 40)]);

test('rechaza mayúsculas, símbolos, espacios y longitudes fuera de rango', function (string $slug) {
    expect(slugEsValido($slug))->toBeFalse();
})->with(['Lima', 'san isidro', 'san_isidro', 'año', 'ab', '', str_repeat('a', 41)]);

test('rechaza cada identificador reservado de config(municas.slugs_reservados)', function () {
    $reservados = config('municas.slugs_reservados');

    expect($reservados)->not->toBeEmpty();

    foreach ($reservados as $reservado) {
        expect(slugEsValido($reservado))->toBeFalse("«{$reservado}» debería estar reservado");
    }
});

test('rechaza valores que no son texto', function () {
    expect(slugEsValido(12345))->toBeFalse()
        ->and(slugEsValido(null))->toBeFalse();
});

test('los mensajes en español distinguen formato inválido de identificador reservado', function () {
    $formato = Validator::make(['slug' => 'Lima'], ['slug' => [new SlugMunicipalidad]])->errors()->first('slug');
    $reservado = Validator::make(['slug' => 'admin'], ['slug' => [new SlugMunicipalidad]])->errors()->first('slug');

    expect($formato)->toContain('minúsculas')
        ->and($reservado)->toContain('reservado');
});
