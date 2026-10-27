<?php

use App\Rules\Dni;
use Illuminate\Support\Facades\Validator;

function dniEsValido(mixed $valor): bool
{
    return Validator::make(['dni' => $valor], ['dni' => [new Dni]])->passes();
}

test('acepta un DNI de exactamente 8 dígitos', function (string $dni) {
    expect(dniEsValido($dni))->toBeTrue();
})->with(['12345678', '00000001', '87654321']);

test('rechaza un DNI con longitud distinta de 8 o con caracteres no numéricos', function (string $dni) {
    expect(dniEsValido($dni))->toBeFalse();
})->with(['1234567', '123456789', '1234567A', '1234 567', ' 12345678', '12345678 ', '１２３４５６７８']);

test('rechaza valores que no son texto', function () {
    expect(dniEsValido(12345678))->toBeFalse()
        ->and(dniEsValido(null))->toBeFalse();
});

test('el mensaje en español indica el campo y el motivo', function () {
    $mensajes = Validator::make(['dni' => '1234567'], ['dni' => [new Dni]])->errors()->get('dni');

    expect($mensajes)->toHaveCount(1)
        ->and($mensajes[0])->toContain('DNI')->toContain('8 dígitos');
});
