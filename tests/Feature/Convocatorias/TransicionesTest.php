<?php

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

// Rojo esperado hasta T343: el comando municas:avanzar-convocatorias (US4-1, US4-2, US4-6,
// US4-7; FR-017, FR-018, FR-021, SC-005, R-65). Las fechas se fijan respecto de la hora de la
// BD: travelTo() no mueve el reloj de MySQL.

beforeEach(function () {
    config(['municas.cache_convocatorias' => true]);
});

function avanzarConvocatorias(): void
{
    expect(Artisan::call('municas:avanzar-convocatorias'))->toBe(0);
}

function estadoGuardado(Convocatoria $convocatoria): EstadoConvocatoria
{
    return convocatoriaFresca($convocatoria)?->estado ?? throw new RuntimeException('La convocatoria ya no existe.');
}

test('una publicada pasa a en postulación al llegar el inicio, y no antes', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $iniciada = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subSecond(), $ahora->addDays(5)));
    $porIniciar = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->addMinutes(2), $ahora->addDays(5)));

    avanzarConvocatorias();

    expect(estadoGuardado($iniciada))->toBe(EstadoConvocatoria::EnPostulacion)
        ->and(estadoGuardado($porIniciar))->toBe(EstadoConvocatoria::Publicada);
});

test('una en postulación pasa a cerrada al llegar el cierre, y no antes', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $vencida = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, plazosDePostulacion($ahora->subDays(3), $ahora->subSecond(), $ahora->addDays(2)));
    $abierta = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, plazosDePostulacion($ahora->subDays(3), $ahora->addMinutes(2), $ahora->addDays(2)));

    avanzarConvocatorias();

    expect(estadoGuardado($vencida))->toBe(EstadoConvocatoria::Cerrada)
        ->and(estadoGuardado($abierta))->toBe(EstadoConvocatoria::EnPostulacion);
});

test('una cerrada pasa a en evaluación al empezar la evaluación curricular', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $enCurso = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cerrada, plazosDePostulacion($ahora->subDays(6), $ahora->subDays(2), $ahora->subSecond()));
    $porEmpezar = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cerrada, plazosDePostulacion($ahora->subDays(6), $ahora->subDays(2), $ahora->addMinutes(2)));

    avanzarConvocatorias();

    expect(estadoGuardado($enCurso))->toBe(EstadoConvocatoria::EnEvaluacion)
        ->and(estadoGuardado($porEmpezar))->toBe(EstadoConvocatoria::Cerrada);
});

test('una corrida pone al día una publicada atrasada en el orden de las transiciones', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $hastaCerrada = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subDays(6), $ahora->subDays(2), $ahora->addDay()));
    $hastaEvaluacion = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subDays(9), $ahora->subDays(5), $ahora->subDay()));

    avanzarConvocatorias();

    expect(estadoGuardado($hastaCerrada))->toBe(EstadoConvocatoria::Cerrada)
        ->and(estadoGuardado($hastaEvaluacion))->toBe(EstadoConvocatoria::EnEvaluacion)
        ->and(array_map(fn ($auditoria): array => [$auditoria->sujeto_id, $auditoria->detalle['estado_anterior'], $auditoria->detalle['estado_nuevo']], auditoriasDe('convocatoria.transicion_automatica')))
        ->toEqualCanonicalizing([
            [$hastaCerrada->id, 'publicada', 'en_postulacion'],
            [$hastaCerrada->id, 'en_postulacion', 'cerrada'],
            [$hastaEvaluacion->id, 'publicada', 'en_postulacion'],
            [$hastaEvaluacion->id, 'en_postulacion', 'cerrada'],
            [$hastaEvaluacion->id, 'cerrada', 'en_evaluacion'],
        ]);
});

test('una segunda corrida no cambia nada ni vuelve a auditar', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subDays(6), $ahora->subDays(2), $ahora->addDay()));

    avanzarConvocatorias();
    $despuesDeLaPrimera = convocatoriaFresca($convocatoria)?->only(['estado', 'version']);
    $auditorias = count(auditoriasDe('convocatoria.transicion_automatica'));

    avanzarConvocatorias();

    expect(convocatoriaFresca($convocatoria)?->only(['estado', 'version']))->toBe($despuesDeLaPrimera)
        ->and(auditoriasDe('convocatoria.transicion_automatica'))->toHaveCount($auditorias);
});

test('cada transición se audita como automática con el tenant explícito, sin actor y con la hora del cronograma', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subMinute(), $ahora->addDays(5)));

    avanzarConvocatorias();

    $auditorias = auditoriasDe('convocatoria.transicion_automatica');

    expect($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->tenant_id)->toBe($municipalidad->id)
        ->and($auditorias[0]->actor_id)->toBeNull()
        ->and($auditorias[0]->sujeto_id)->toBe($convocatoria->id)
        ->and(conClavesOrdenadas($auditorias[0]->detalle))->toBe(conClavesOrdenadas([
            'estado_anterior' => 'publicada',
            'estado_nuevo' => 'en_postulacion',
            'programada_en' => $convocatoria->postulacion_inicio_en?->toIso8601String(),
        ]));
});

test('una transición sube la versión: un formulario abierto antes recibe el aviso de cambio', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subMinute(), $ahora->addDays(5)));

    avanzarConvocatorias();

    expect(convocatoriaFresca($convocatoria)?->version)->toBe($convocatoria->version + 1);
});

test('los estados sin transición automática no cambian aunque sus fechas hayan pasado', function (EstadoConvocatoria $estado) {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, $estado, plazosDePostulacion($ahora->subDays(9), $ahora->subDays(5), $ahora->subDay()));

    avanzarConvocatorias();

    expect(estadoGuardado($convocatoria))->toBe($estado)
        ->and(auditoriasDe('convocatoria.transicion_automatica'))->toBe([]);
})->with([
    'borrador' => EstadoConvocatoria::Borrador,
    'en evaluación' => EstadoConvocatoria::EnEvaluacion,
    'finalizada' => EstadoConvocatoria::Finalizada,
    'desierta' => EstadoConvocatoria::Desierta,
    'cancelada' => EstadoConvocatoria::Cancelada,
]);

test('una cerrada nunca vuelve a publicada ni a en postulación por el comando', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cerrada, plazosDePostulacion($ahora->addDay(), $ahora->addDays(5)));

    avanzarConvocatorias();

    expect(estadoGuardado($convocatoria))->toBe(EstadoConvocatoria::Cerrada);
});

test('las convocatorias de todas las municipalidades avanzan, también las de una suspendida', function () {
    $ahora = horaDeLaBd();
    $activa = convocatoriaDelPortal(Municipalidad::factory()->create(), EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subMinute(), $ahora->addDays(5)));
    $deSuspendida = convocatoriaDelPortal(Municipalidad::factory()->suspendida()->create(), EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subMinute(), $ahora->addDays(5)));

    avanzarConvocatorias();

    expect(estadoGuardado($activa))->toBe(EstadoConvocatoria::EnPostulacion)
        ->and(estadoGuardado($deSuspendida))->toBe(EstadoConvocatoria::EnPostulacion);
});

test('si cambió algo, borra la caché del portal; si no, la conserva', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subMinute(), $ahora->addDays(5)));
    $clave = 'portal-convocatorias:'.basename(base_path());
    propsDelPortal(route('portal.index'));
    propsDelPortal(route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]));

    avanzarConvocatorias();

    expect(Cache::has("{$clave}:indice"))->toBeFalse()
        ->and(Cache::has("{$clave}:detalle:{$convocatoria->id}"))->toBeFalse();

    propsDelPortal(route('portal.index'));
    avanzarConvocatorias();

    expect(Cache::has("{$clave}:indice"))->toBeTrue();
});

test('el comando está programado cada minuto y sin solaparse', function () {
    Artisan::call('schedule:list');
    $lista = Artisan::output();

    expect($lista)->toMatch('/\*\s+\*\s+\*\s+\*\s+\*\s+php artisan municas:avanzar-convocatorias/');

    $evento = collect(app(Schedule::class)->events())
        ->first(fn ($evento): bool => str_contains((string) $evento->command, 'municas:avanzar-convocatorias'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('* * * * *')
        ->and($evento->withoutOverlapping)->toBeTrue();
});
