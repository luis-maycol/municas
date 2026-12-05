<?php

use App\Contracts\FirmadorDocumental;
use App\Services\DatosDeConstancia;
use App\Services\SelloIntegridadFirmador;
use Carbon\CarbonImmutable;

// Rojo esperado hasta T387: FirmadorDocumental y SelloIntegridadFirmador (Regla 9, R-86, R-88).

/**
 * Datos de una constancia enviada a las 23:59:59.999999 de Lima del 15/12/2026.
 */
function datosDeConstanciaDePrueba(string $huella = ''): DatosDeConstancia
{
    return new DatosDeConstancia(
        codigo: '7K3PQ9XD2M',
        numero: 2,
        enviadaEn: CarbonImmutable::parse('2026-12-15 23:59:59.999999', 'America/Lima'),
        huella: $huella !== '' ? $huella : str_repeat('a', 64),
    );
}

test('el sello es el SHA-256 de código, número, hora del envío en UTC con microsegundos y huella', function () {
    $sello = (new SelloIntegridadFirmador)->sellar(datosDeConstanciaDePrueba());

    expect($sello->valor)->toBe(hash('sha256', '7K3PQ9XD2M|2|2026-12-16T04:59:59.999999Z|'.str_repeat('a', 64)));
});

test('verificar() devuelve verdadero solo si el sello coincide con los datos', function () {
    $firmador = new SelloIntegridadFirmador;
    $sello = $firmador->sellar(datosDeConstanciaDePrueba())->valor;

    expect($firmador->verificar(datosDeConstanciaDePrueba(), $sello))->toBeTrue()
        ->and($firmador->verificar(datosDeConstanciaDePrueba(str_repeat('b', 64)), $sello))->toBeFalse()
        ->and($firmador->verificar(datosDeConstanciaDePrueba(), str_repeat('0', 64)))->toBeFalse();
});

test('la interfaz FirmadorDocumental usa por defecto el sello de integridad', function () {
    expect(app(FirmadorDocumental::class))->toBeInstanceOf(SelloIntegridadFirmador::class);
});
