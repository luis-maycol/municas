<?php

use App\Enums\EstadoSolicitudDemo;
use App\Models\Auditoria;
use App\Models\SolicitudDemo;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// Rojo esperado hasta T185: modelo (T178), AnonimizarSolicitudDemo (T183) y comando municas:anonimizar-demos (T185).

/**
 * Fija la antigüedad con la hora de la BD (nunca `travelTo()`, que no mueve el reloj de MySQL).
 */
function recibidaHace(SolicitudDemo $solicitud, string $intervalo): void
{
    DB::update("UPDATE solicitudes_demo SET recibida_en = CURRENT_TIMESTAMP(6) - {$intervalo} WHERE id = ?", [$solicitud->id]);
}

/**
 * @return list<Auditoria>
 */
function auditoriasDeAnonimizacionProgramada(): array
{
    return consultarSinAislamiento(fn (): array => Auditoria::query()->where('accion', 'demo.anonimizacion_programada')->orderBy('id')->get()->all());
}

test('anonimiza solo la solicitud que cumplió 12 meses y conserva lo que no es de contacto', function () {
    $vencida = SolicitudDemo::factory()->atendida()->create(['nota' => 'Se hizo la demo.']);
    $vigente = SolicitudDemo::factory()->create();
    recibidaHace($vencida, 'INTERVAL 12 MONTH - INTERVAL 1 SECOND');
    recibidaHace($vigente, 'INTERVAL 12 MONTH + INTERVAL 1 SECOND');
    $antes = $vencida->fresh();

    $this->artisan('municas:anonimizar-demos')->assertSuccessful();

    $anonimizada = $vencida->fresh();
    expect($anonimizada->nombre)->toBeNull()
        ->and($anonimizada->cargo)->toBeNull()
        ->and($anonimizada->correo)->toBeNull()
        ->and($anonimizada->celular)->toBeNull()
        ->and($anonimizada->mensaje)->toBeNull()
        ->and($anonimizada->anonimizada_en)->not->toBeNull()
        ->and($anonimizada->estaAnonimizada())->toBeTrue()
        ->and($anonimizada->municipalidad_declarada)->toBe($antes->municipalidad_declarada)
        ->and($anonimizada->estado)->toBe(EstadoSolicitudDemo::Atendida)
        ->and($anonimizada->nota)->toBe('Se hizo la demo.')
        ->and($anonimizada->recibida_en->equalTo($antes->recibida_en))->toBeTrue()
        ->and($anonimizada->atendida_en->equalTo($antes->atendida_en))->toBeTrue()
        ->and($vigente->fresh()->estaAnonimizada())->toBeFalse()
        ->and($vigente->fresh()->correo)->toBe($vigente->correo);
});

test('una pendiente vencida se anonimiza y sigue pendiente', function () {
    $solicitud = SolicitudDemo::factory()->create();
    recibidaHace($solicitud, 'INTERVAL 13 MONTH');

    $this->artisan('municas:anonimizar-demos')->assertSuccessful();

    expect($solicitud->fresh())
        ->estado->toBe(EstadoSolicitudDemo::Pendiente)
        ->correo->toBeNull();
});

test('recupera en una sola ejecución varias vencidas de días distintos', function () {
    $solicitudes = SolicitudDemo::factory()->count(3)->create();
    recibidaHace($solicitudes[0], 'INTERVAL 12 MONTH - INTERVAL 1 DAY');
    recibidaHace($solicitudes[1], 'INTERVAL 12 MONTH - INTERVAL 3 DAY');
    recibidaHace($solicitudes[2], 'INTERVAL 14 MONTH');

    $this->artisan('municas:anonimizar-demos')->assertSuccessful();

    expect(SolicitudDemo::query()->whereNull('anonimizada_en')->count())->toBe(0);
});

test('es repetible: la segunda ejecución no cambia nada y cada una se audita con su cantidad', function () {
    $solicitud = SolicitudDemo::factory()->create();
    recibidaHace($solicitud, 'INTERVAL 12 MONTH - INTERVAL 1 SECOND');

    $this->artisan('municas:anonimizar-demos')->assertSuccessful();
    $primera = $solicitud->fresh();

    $this->artisan('municas:anonimizar-demos')->assertSuccessful();

    expect($solicitud->fresh()->anonimizada_en->equalTo($primera->anonimizada_en))->toBeTrue();

    $auditorias = auditoriasDeAnonimizacionProgramada();
    expect($auditorias)->toHaveCount(2)
        ->and($auditorias[0]->tenant_id)->toBeNull()
        ->and($auditorias[0]->actor_id)->toBeNull()
        ->and(conClavesOrdenadas($auditorias[0]->detalle))->toBe(['cantidad' => 1, 'ids' => [$solicitud->id]])
        ->and(conClavesOrdenadas($auditorias[1]->detalle))->toBe(['cantidad' => 0, 'ids' => []])
        ->and(consultarSinAislamiento(fn (): int => Auditoria::query()->where('accion', 'demo.anonimizada')->count()))->toBe(0);
});

test('el plazo sale de la configuración', function () {
    config()->set('municas.demo_conservacion_meses', 6);
    $vencida = SolicitudDemo::factory()->create();
    $vigente = SolicitudDemo::factory()->create();
    recibidaHace($vencida, 'INTERVAL 6 MONTH - INTERVAL 1 SECOND');
    recibidaHace($vigente, 'INTERVAL 6 MONTH + INTERVAL 1 SECOND');

    $this->artisan('municas:anonimizar-demos')->assertSuccessful();

    expect($vencida->fresh()->estaAnonimizada())->toBeTrue()
        ->and($vigente->fresh()->estaAnonimizada())->toBeFalse();
});

test('el comando está programado a diario a las 03:00 de Lima sin solaparse', function () {
    $evento = collect(Schedule::events())
        ->first(fn (Event $evento): bool => str_contains((string) $evento->command, 'municas:anonimizar-demos'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('0 3 * * *')
        ->and($evento->timezone)->toBe('America/Lima')
        ->and($evento->withoutOverlapping)->toBeTrue();
});
