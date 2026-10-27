<?php

use App\Models\CambioCorreo;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\SolicitudEliminacionCuenta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

test('las columnas datetime(6) asignadas desde PHP conservan los microsegundos', function (Closure $crear, string $columna) {
    $instante = CarbonImmutable::parse('2026-10-23 15:04:05.123456', 'UTC');
    /** @var Model $modelo */
    $modelo = $crear();

    $modelo->forceFill([$columna => $instante])->save();

    expect($modelo->fresh()->{$columna}->format('Y-m-d H:i:s.u'))->toBe('2026-10-23 15:04:05.123456');
})->with([
    'Postulante' => [fn (): Postulante => crearPostulante(), 'politica_aceptada_en'],
    'CambioCorreo' => [fn (): CambioCorreo => CambioCorreo::factory()->for(crearPostulante()->user)->create(), 'vence_en'],
    'SolicitudCorreccionIdentidad' => [fn (): SolicitudCorreccionIdentidad => SolicitudCorreccionIdentidad::factory()->for(crearPostulante())->create(), 'revision_vence_en'],
    'SolicitudEliminacionCuenta' => [fn (): SolicitudEliminacionCuenta => SolicitudEliminacionCuenta::factory()->for(crearPostulante())->create(), 'revisada_en'],
]);
