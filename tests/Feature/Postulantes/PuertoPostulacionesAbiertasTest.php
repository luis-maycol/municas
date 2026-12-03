<?php

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Contracts\PostulacionesDelPeriodo;
use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Services\PostulacionesDelPostulante;
use App\Services\ResumenDePlataforma;
use Carbon\CarbonImmutable;

// Rojo esperado hasta T426: PostulacionesDelPostulante implementa los puertos de la 001 y la 002
// y reemplaza a SinPostulaciones (R-91, ADR-10). La hora se fija respecto de la BD.

/**
 * Postulación del postulante en el estado pedido de la factory, en una convocatoria cuyo cierre
 * es `$cierre`.
 */
function postulacionConCierre(Postulante $postulante, string $estado, CarbonImmutable $cierre): Postulacion
{
    $convocatoria = convocatoriaAbierta(Municipalidad::factory()->create(), $cierre, plazosDePostulacion($cierre->subDays(5), $cierre));
    $puesto = puestoDe($convocatoria);

    return enContextoGlobal(fn (): Postulacion => Postulacion::factory()
        ->de($puesto)
        ->{$estado}()
        ->create(['postulante_id' => $postulante->id])
        ->refresh());
}

test('los dos puertos resuelven al lector real de postulaciones', function () {
    expect(app(PostulacionesAbiertasDelPostulante::class))->toBeInstanceOf(PostulacionesDelPostulante::class)
        ->and(app(PostulacionesDelPeriodo::class))->toBeInstanceOf(PostulacionesDelPostulante::class)
        ->and(app(PostulacionesAbiertasDelPostulante::class)->existe(crearPostulante()))->toBeFalse();
});

test('existe() solo cuenta una postulación enviada cuya convocatoria no cerró', function (string $estado, int $cierreEnHoras, bool $esperado) {
    $postulante = crearPostulante();
    postulacionConCierre($postulante, $estado, horaDeLaBd()->addHours($cierreEnHoras));
    $puerto = app(PostulacionesAbiertasDelPostulante::class);

    app()->forgetScopedInstances();

    expect($puerto->existe($postulante))->toBe($esperado)
        ->and($puerto->existe(crearPostulante()))->toBeFalse();
})->with([
    'enviada y abierta' => ['enviada', 1, true],
    'enviada y cerrada' => ['enviada', -1, false],
    'retirada' => ['retirada', 1, false],
    'borrador' => ['borrador', 1, false],
]);

test('una convocatoria cancelada no está abierta aunque su cierre no haya llegado', function () {
    $postulante = crearPostulante();
    $postulacion = postulacionConCierre($postulante, 'enviada', horaDeLaBd()->addDay());

    enContextoGlobal(fn () => Convocatoria::query()->whereKey($postulacion->convocatoria_id)->update(['estado' => EstadoConvocatoria::Cancelada, 'cancelada_en' => horaDeLaBd()]));

    expect(app(PostulacionesAbiertasDelPostulante::class)->existe($postulante))->toBeFalse();
});

test('el resumen del Súper Admin cuenta los envíos del mes en hora de Lima', function () {
    $inicioDelMes = horaDeLaBd()->setTimezone('America/Lima')->startOfMonth()->utc();
    $finDelMes = $inicioDelMes->setTimezone('America/Lima')->addMonth()->utc();

    $enviadaEn = function (CarbonImmutable $instante, string $estado = 'enviada'): void {
        $postulacion = postulacionConCierre(crearPostulante(), $estado, horaDeLaBd()->addDay());

        enContextoGlobal(fn () => Postulacion::query()->whereKey($postulacion->id)->update(['primer_envio_en' => $instante->format('Y-m-d H:i:s.u')]));
    };

    $enviadaEn($inicioDelMes);
    $enviadaEn($finDelMes->subSecond());
    $enviadaEn($inicioDelMes->subSecond());
    $enviadaEn($finDelMes);
    $enviadaEn($inicioDelMes, 'retirada');
    postulacionConCierre(crearPostulante(), 'borrador', horaDeLaBd()->addDay());

    app()->forgetScopedInstances();

    expect(app(PostulacionesDelPeriodo::class)->contar($inicioDelMes, $finDelMes))->toBe(2)
        ->and(app(ResumenDePlataforma::class)->indicadores()['postulaciones_mes'])->toBe(2);
});
