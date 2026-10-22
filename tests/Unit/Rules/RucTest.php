<?php

use App\Rules\Ruc;
use Illuminate\Support\Facades\Validator;

function rucEsValido(mixed $valor): bool
{
    return Validator::make(['ruc' => $valor], ['ruc' => [new Ruc]])->passes();
}

test('acepta RUC de 11 dígitos que empieza con 20 y tiene dígito verificador correcto', function (string $ruc) {
    expect(rucEsValido($ruc))->toBeTrue();
})->with(['20131312955', '20100070970']);

test('rechaza un RUC con longitud distinta de 11 o con caracteres no numéricos', function (string $ruc) {
    expect(rucEsValido($ruc))->toBeFalse();
})->with(['2013131295', '201313129555', '2013131295A', '', '2013 1312955']);

test('rechaza un RUC que no empieza con 20', function () {
    expect(rucEsValido('10131312955'))->toBeFalse();
});

test('rechaza un RUC con dígito verificador incorrecto', function () {
    expect(rucEsValido('20131312954'))->toBeFalse();
});

test('rechaza valores que no son texto', function () {
    expect(rucEsValido(20131312955))->toBeFalse()
        ->and(rucEsValido(null))->toBeFalse();
});

test('el mensaje en español indica el motivo', function () {
    $mensajes = Validator::make(['ruc' => '10131312955'], ['ruc' => [new Ruc]])->errors()->get('ruc');

    expect($mensajes)->toHaveCount(1)
        ->and($mensajes[0])->toContain('RUC')->toContain('20');
});
