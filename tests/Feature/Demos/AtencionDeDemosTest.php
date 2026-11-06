<?php

use App\Enums\EstadoSolicitudDemo;
use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\SolicitudDemo;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T184: modelo (T178), policy y request (T182), acciones (T183) y controlador y rutas (T184).

/**
 * Auditorías de demo, leídas sin aislamiento.
 *
 * @return list<Auditoria>
 */
function auditoriasDeDemo(): array
{
    return consultarSinAislamiento(fn (): array => Auditoria::query()->where('accion', 'like', 'demo.%')->orderBy('id')->get()->all());
}

/**
 * Ninguna auditoría de demo contiene los datos personales ni el texto libre de la solicitud.
 */
function auditoriasSinDatosPersonales(SolicitudDemo $original, ?string $nota = null): void
{
    $prohibidos = array_filter([$original->nombre, $original->correo, $original->celular, $original->mensaje, $original->cargo, $nota]);

    foreach (auditoriasDeDemo() as $auditoria) {
        $texto = (string) json_encode($auditoria->detalle, JSON_UNESCAPED_UNICODE);

        foreach ($prohibidos as $dato) {
            expect($texto)->not->toContain($dato);
        }
    }
}

test('la lista filtra por estado: pendiente por defecto, atendida, descartada y todas', function () {
    $superAdmin = superAdminConDobleFactor();
    $pendiente = SolicitudDemo::factory()->create();
    $atendida = SolicitudDemo::factory()->atendida($superAdmin)->create();
    $descartada = SolicitudDemo::factory()->descartada($superAdmin)->create();

    $ids = fn (?string $estado): array => collect(
        $this->actingAs($superAdmin)
            ->get(route('admin.demos.index', $estado === null ? [] : ['estado' => $estado]))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/demos/index'))
            ->viewData('page')['props']['solicitudes']['data'],
    )->pluck('id')->sort()->values()->all();

    expect($ids(null))->toBe([$pendiente->id])
        ->and($ids('pendiente'))->toBe([$pendiente->id])
        ->and($ids('atendida'))->toBe([$atendida->id])
        ->and($ids('descartada'))->toBe([$descartada->id])
        ->and($ids('todas'))->toBe([$pendiente->id, $atendida->id, $descartada->id]);
});

test('la lista envía los datos de la solicitud con fechas ISO para mostrarlas en hora de Lima', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->create([
        'nombre' => 'Rosa Huamán',
        'recibida_en' => '2026-10-15 14:30:00.000000',
    ]);

    $this->actingAs($superAdmin)
        ->get(route('admin.demos.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/demos/index')
            ->where('estado', 'pendiente')
            ->has('solicitudes.data', 1)
            ->where('solicitudes.data.0.id', $solicitud->id)
            ->where('solicitudes.data.0.nombre', 'Rosa Huamán')
            ->where('solicitudes.data.0.municipalidad_declarada', $solicitud->municipalidad_declarada)
            ->where('solicitudes.data.0.correo', $solicitud->correo)
            ->where('solicitudes.data.0.estado', 'pendiente')
            ->where('solicitudes.data.0.recibida_en', '2026-10-15T14:30:00+00:00')
            ->where('solicitudes.data.0.anonimizada', false)
        );
});

test('atender con nota la marca atendida con la hora de la BD y la audita sin datos personales', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->create();
    $reloj = app(RelojDeBaseDeDatos::class);
    $antes = $reloj->ahora();

    $this->actingAs($superAdmin)
        ->patch(route('admin.demos.update', $solicitud), ['decision' => 'atender', 'nota' => 'Demo agendada para el lunes con la jefa de RRHH.'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $despues = $reloj->ahora();
    $atendida = $solicitud->fresh();

    expect($atendida->estado)->toBe(EstadoSolicitudDemo::Atendida)
        ->and($atendida->atendida_por)->toBe($superAdmin->id)
        ->and($atendida->atendida_en->betweenIncluded($antes, $despues))->toBeTrue()
        ->and($atendida->nota)->toBe('Demo agendada para el lunes con la jefa de RRHH.')
        ->and($atendida->correo)->toBe($solicitud->correo);

    $auditoria = collect(auditoriasDeDemo())->sole();
    expect($auditoria->accion)->toBe('demo.atendida')
        ->and($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->detalle)->toBe(['solicitud_id' => $solicitud->id]);

    auditoriasSinDatosPersonales($solicitud, 'Demo agendada para el lunes con la jefa de RRHH.');
});

test('la nota admite 1 000 caracteres y rechaza 1 001', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->create();

    $this->actingAs($superAdmin)
        ->patchJson(route('admin.demos.update', $solicitud), ['decision' => 'atender', 'nota' => str_repeat('a', 1001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('nota');
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitudDemo::Pendiente);

    $this->actingAs($superAdmin)
        ->patch(route('admin.demos.update', $solicitud), ['decision' => 'atender', 'nota' => str_repeat('a', 1000)])
        ->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitudDemo::Atendida);
});

test('una decisión distinta de atender o descartar se rechaza', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->create();

    $this->actingAs($superAdmin)
        ->patchJson(route('admin.demos.update', $solicitud), ['decision' => 'aprobar'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('decision');
});

test('descartar la pasa a descartada y vacía sus datos de contacto en la misma operación', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->create();

    $this->actingAs($superAdmin)
        ->patch(route('admin.demos.update', $solicitud), ['decision' => 'descartar'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $descartada = $solicitud->fresh();

    expect($descartada->estado)->toBe(EstadoSolicitudDemo::Descartada)
        ->and($descartada->atendida_por)->toBe($superAdmin->id)
        ->and($descartada->atendida_en)->not->toBeNull()
        ->and($descartada->nombre)->toBeNull()
        ->and($descartada->cargo)->toBeNull()
        ->and($descartada->correo)->toBeNull()
        ->and($descartada->celular)->toBeNull()
        ->and($descartada->mensaje)->toBeNull()
        ->and($descartada->anonimizada_en)->not->toBeNull()
        ->and($descartada->municipalidad_declarada)->toBe($solicitud->municipalidad_declarada);

    $auditoria = collect(auditoriasDeDemo())->sole();
    expect($auditoria->accion)->toBe('demo.descartada')
        ->and($auditoria->detalle)->toBe(['solicitud_id' => $solicitud->id]);

    auditoriasSinDatosPersonales($solicitud);
});

test('atender o descartar una solicitud que ya no está pendiente responde 422 sin cambios', function (string $estado, string $decision) {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->{$estado}($superAdmin)->create();
    $antes = $solicitud->fresh()->toArray();

    $this->actingAs($superAdmin)
        ->patchJson(route('admin.demos.update', $solicitud), ['decision' => $decision])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['estado' => 'Esta solicitud ya no está pendiente.']);

    expect($solicitud->fresh()->toArray())->toBe($antes)
        ->and(auditoriasDeDemo())->toBe([]);
})->with([
    'atender una atendida' => ['atendida', 'atender'],
    'descartar una atendida' => ['atendida', 'descartar'],
    'atender una descartada' => ['descartada', 'atender'],
    'descartar una descartada' => ['descartada', 'descartar'],
]);

test('una solicitud anonimizada que sigue pendiente puede atenderse', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->anonimizada()->create();

    $this->actingAs($superAdmin)
        ->patch(route('admin.demos.update', $solicitud), ['decision' => 'atender'])
        ->assertSessionHasNoErrors();

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitudDemo::Atendida);
});

test('RRHH, evaluador y postulante reciben 403 en la lista, la atención y la anonimización, sin cambios', function (string $tipoDeCuenta) {
    $municipalidad = Municipalidad::factory()->create();
    $usuario = match ($tipoDeCuenta) {
        'rrhh' => crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor()),
        'evaluador' => crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor()),
        'postulante' => crearUsuarioGlobal(),
    };
    $solicitud = SolicitudDemo::factory()->create();
    $antes = $solicitud->fresh()->toArray();

    $this->actingAs($usuario)->get(route('admin.demos.index'))->assertForbidden();
    $this->actingAs($usuario)->patch(route('admin.demos.update', $solicitud), ['decision' => 'atender'])->assertForbidden();
    $this->actingAs($usuario)->patch(route('admin.demos.update', $solicitud), ['decision' => 'descartar'])->assertForbidden();
    $this->actingAs($usuario)->post(route('admin.demos.anonimizar', $solicitud))->assertForbidden();

    expect($solicitud->fresh()->toArray())->toBe($antes)
        ->and(auditoriasDeDemo())->toBe([]);
})->with(['rrhh', 'evaluador', 'postulante']);
