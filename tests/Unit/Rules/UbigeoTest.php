<?php

use App\Rules\Ubigeo;
use Illuminate\Support\Facades\Validator;

function ubigeoEsValido(mixed $valor): bool
{
    return Validator::make(['ubigeo' => $valor], ['ubigeo' => [new Ubigeo]])->passes();
}

test('acepta un ubigeo de exactamente 6 dígitos', function (string $ubigeo) {
    expect(ubigeoEsValido($ubigeo))->toBeTrue();
})->with(['150101', '050101', '000000']);

test('rechaza un ubigeo que no tiene 6 dígitos', function (string $ubigeo) {
    expect(ubigeoEsValido($ubigeo))->toBeFalse();
})->with(['15010', '1501011', '15010A', '', '15 101']);

test('rechaza valores que no son texto', function () {
    expect(ubigeoEsValido(150101))->toBeFalse()
        ->and(ubigeoEsValido(null))->toBeFalse();
});

test('el mensaje en español indica el motivo', function () {
    $mensajes = Validator::make(['ubigeo' => '1234'], ['ubigeo' => [new Ubigeo]])->errors()->get('ubigeo');

    expect($mensajes)->toHaveCount(1)
        ->and($mensajes[0])->toContain('ubigeo')->toContain('6 dígitos');
});
