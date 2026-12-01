<?php

use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\PeriodoContratado;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\Notification;

// Rojo esperado hasta T200: modelo (T196), ResolverCambioPlan y su request (T198) y CambioPlanController con sus rutas (T200).

beforeEach(fn () => Notification::fake());

/**
 * IDs de la lista del Súper Admin con el filtro dado.
 *
 * @return list<int>
 */
function idsDeLaListaDeCambios(User $superAdmin, ?string $estado): array
{
    $props = propsDeInertia(test()->actingAs($superAdmin)->get(route('admin.cambios-plan.index', $estado === null ? [] : ['estado' => $estado])));

    return collect($props['solicitudes']['data'])->pluck('id')->sort()->values()->all();
}

test('la lista filtra por estado: pendiente por defecto, aprobada, rechazada y retirada', function () {
    $superAdmin = superAdminConDobleFactor();
    $basico = planDeCambio('Básico');
    $estandar = planDeCambio('Estándar');
    $creadas = [];

    foreach (['pendiente', 'aprobada', 'rechazada', 'retirada'] as $estado) {
        [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
        $creadas[$estado] = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id], fn ($f) => match ($estado) {
            'pendiente' => $f,
            'aprobada' => $f->aprobada($superAdmin),
            'rechazada' => $f->rechazada($superAdmin),
            'retirada' => $f->retirada($rrhh),
        })->id;
    }

    expect(idsDeLaListaDeCambios($superAdmin, null))->toBe([$creadas['pendiente']])
        ->and(idsDeLaListaDeCambios($superAdmin, 'pendiente'))->toBe([$creadas['pendiente']])
        ->and(idsDeLaListaDeCambios($superAdmin, 'aprobada'))->toBe([$creadas['aprobada']])
        ->and(idsDeLaListaDeCambios($superAdmin, 'rechazada'))->toBe([$creadas['rechazada']])
        ->and(idsDeLaListaDeCambios($superAdmin, 'retirada'))->toBe([$creadas['retirada']])
        ->and(idsDeLaListaDeCambios($superAdmin, 'otro'))->toBe([$creadas['pendiente']]);
});

test('cada pendiente trae los datos de la solicitud, el precio a aplicar, los límites superados y si la municipalidad está activa', function () {
    $superAdmin = superAdminConDobleFactor();
    $estandar = planDeCambio('Estándar', ['max_usuarios' => 10, 'max_almacenamiento_mb' => 5000]);
    $menor = planDeCambio('Menor', ['max_usuarios' => 1, 'max_almacenamiento_mb' => 1]);
    $menor->forceFill(['precio_trimestral_centimos' => 80000])->save();
    [$municipalidad, $rrhh] = municipalidadEnPlan($estandar, PeriodoContratado::Anual, [
        'razon_social' => 'Municipalidad Distrital de Carmen Alto',
    ]);
    ocuparAlmacenamiento($municipalidad, 2 * 1024 * 1024);
    crearUsuarioGlobal(User::factory()->evaluador($municipalidad));
    $pendiente = crearSolicitudCambioPlan($municipalidad, [
        'solicitada_por' => $rrhh->id,
        'plan_solicitado_id' => $menor->id,
        'periodo_solicitado' => PeriodoContratado::Trimestral,
        'comentario' => 'Reducimos personal este año.',
        'enviada_en' => '2026-11-01 13:00:00.000000',
    ]);

    $fila = collect(propsDeInertia($this->actingAs($superAdmin)->get(route('admin.cambios-plan.index')))['solicitudes']['data'])->sole();

    expect($fila)->toMatchArray([
        'id' => $pendiente->id,
        'municipalidad' => 'Municipalidad Distrital de Carmen Alto',
        'plan_actual' => 'Estándar',
        'periodo_actual' => 'anual',
        'precio_actual_centimos' => 290000,
        'plan_solicitado' => 'Menor',
        'periodo_solicitado' => 'trimestral',
        'comentario' => 'Reducimos personal este año.',
        'enviada_en' => '2026-11-01T13:00:00+00:00',
        'estado' => 'pendiente',
        'precio_a_aplicar_centimos' => 80000,
        'limites_superados' => ['usuarios', 'almacenamiento'],
        'municipalidad_activa' => true,
    ]);
});

test('la lista se pagina de 20 en 20', function () {
    $superAdmin = superAdminConDobleFactor();
    $basico = planDeCambio('Básico');
    $estandar = planDeCambio('Estándar');

    foreach (range(1, 21) as $ignorado) {
        [$municipalidad] = municipalidadEnPlan($basico);
        crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id]);
    }

    $props = propsDeInertia($this->actingAs($superAdmin)->get(route('admin.cambios-plan.index')));

    expect($props['solicitudes']['data'])->toHaveCount(20)
        ->and($props['solicitudes']['total'])->toBe(21);
});

test('rechazar sin observación responde 422 y la solicitud sigue pendiente', function (array $datos) {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Básico'));
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => planDeCambio('Estándar')->id]);

    $this->actingAs(superAdminConDobleFactor())
        ->patchJson(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'rechazar', ...$datos])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('observacion');

    expect(solicitudReleida($pendiente)->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente);
})->with([
    'sin observación' => [[]],
    'observación vacía' => [['observacion' => '']],
    'observación de 1 001' => [['observacion' => str_repeat('a', 1001)]],
]);

test('rechazar con observación la deja rechazada con la hora de la BD y la municipalidad conserva su plan', function () {
    $superAdmin = superAdminConDobleFactor();
    $basico = planDeCambio('Básico');
    [$municipalidad] = municipalidadEnPlan($basico, PeriodoContratado::Mensual);
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => planDeCambio('Estándar')->id]);
    $reloj = app(RelojDeBaseDeDatos::class);
    $antes = $reloj->ahora();
    $observacion = str_repeat('o', 1000);

    $this->actingAs($superAdmin)
        ->patch(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'rechazar', 'observacion' => $observacion])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $rechazada = solicitudReleida($pendiente);
    $releida = Municipalidad::query()->findOrFail($municipalidad->id);

    expect($rechazada->estado)->toBe(EstadoSolicitudCambioPlan::Rechazada)
        ->and($rechazada->observacion)->toBe($observacion)
        ->and($rechazada->resuelta_por)->toBe($superAdmin->id)
        ->and($rechazada->resuelta_en->betweenIncluded($antes, $reloj->ahora()))->toBeTrue()
        ->and($rechazada->precio_aplicado_centimos)->toBeNull()
        ->and($releida->plan_id)->toBe($basico->id)
        ->and($releida->periodo)->toBe(PeriodoContratado::Mensual)
        ->and($releida->precio_pactado_centimos)->toBe(29000);
});

test('aprobar no admite observación ni le falta el precio esperado', function (array $datos, string $campo) {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Básico'));
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => planDeCambio('Estándar')->id, 'periodo_solicitado' => PeriodoContratado::Anual]);

    $this->actingAs(superAdminConDobleFactor())
        ->patchJson(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'aprobar', ...$datos])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(solicitudReleida($pendiente)->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente);
})->with([
    'con observación' => [['precio_esperado_centimos' => 290000, 'observacion' => 'No corresponde.'], 'observacion'],
    'sin precio esperado' => [[], 'precio_esperado_centimos'],
    'precio esperado no entero' => [['precio_esperado_centimos' => 'abc'], 'precio_esperado_centimos'],
    'decisión desconocida' => [['decision' => 'archivar'], 'decision'],
]);

test('resolver una solicitud ya resuelta responde 422 «La solicitud ya fue resuelta» y no la cambia', function (string $estado, array $datos) {
    $superAdmin = superAdminConDobleFactor();
    $basico = planDeCambio('Básico');
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    $solicitud = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => planDeCambio('Estándar')->id, 'periodo_solicitado' => PeriodoContratado::Anual], fn ($f) => match ($estado) {
        'aprobada' => $f->aprobada($superAdmin),
        'rechazada' => $f->rechazada($superAdmin),
        'retirada' => $f->retirada($rrhh),
    });

    $this->actingAs($superAdmin)
        ->patchJson(route('admin.cambios-plan.update', $solicitud->id), $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['estado' => 'La solicitud ya fue resuelta']);

    expect(solicitudReleida($solicitud)->estado->value)->toBe($estado)
        ->and(Municipalidad::query()->findOrFail($municipalidad->id)->plan_id)->toBe($basico->id);
})->with([
    'aprobada' => 'aprobada',
    'rechazada' => 'rechazada',
    'retirada' => 'retirada',
])->with([
    'al aprobar' => [['decision' => 'aprobar', 'precio_esperado_centimos' => 290000]],
    'al rechazar' => [['decision' => 'rechazar', 'observacion' => 'Otra vez.']],
]);

test('RRHH y evaluador reciben 403 en /admin/cambios-plan (rol insuficiente) y nada cambia', function (string $rol) {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'));
    $usuario = $rol === 'rrhh' ? $rrhh : crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => planDeCambio('Estándar')->id, 'periodo_solicitado' => PeriodoContratado::Anual]);

    $this->actingAs($usuario)->get('/admin/cambios-plan')->assertForbidden();
    $this->actingAs($usuario)
        ->patch("/admin/cambios-plan/{$pendiente->id}", ['decision' => 'aprobar', 'precio_esperado_centimos' => 290000])
        ->assertForbidden();

    expect(solicitudReleida($pendiente)->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente);
})->with(['rrhh', 'evaluador']);
