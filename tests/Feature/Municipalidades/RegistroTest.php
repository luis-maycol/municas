<?php

use App\Enums\EstadoInvitacion;
use App\Enums\EstadoMunicipalidad;
use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;
use App\Notifications\InvitacionRecibida;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

// Rojo esperado hasta T049: estas pruebas pasan por la ruta POST /admin/municipalidades.

/**
 * @return Collection<int, Invitacion>
 */
function invitacionesDeTodas(): Collection
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => Invitacion::query()->get(),
    );
}

test('un alta válida deja la municipalidad activa con su plan, invita al primer RRHH y audita', function () {
    Notification::fake();
    $datos = datosDeAltaDeMunicipalidad();

    $this->actingAs(superAdminConDobleFactor())
        ->post(route('admin.municipalidades.store'), $datos)
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $municipalidad = Municipalidad::query()->where('slug', 'huamanga')->firstOrFail();
    expect($municipalidad->estado)->toBe(EstadoMunicipalidad::Activa)
        ->and($municipalidad->plan_id)->toBe($datos['plan_id'])
        ->and($municipalidad->ruc)->toBe($datos['ruc']);

    $invitaciones = invitacionesDeTodas();
    expect($invitaciones)->toHaveCount(1);

    $invitacion = $invitaciones->first();
    $esperado = app(RelojDeBaseDeDatos::class)->ahora()->addDays(7);
    expect($invitacion->estado)->toBe(EstadoInvitacion::Pendiente)
        ->and($invitacion->rol)->toBe(Rol::Rrhh)
        ->and($invitacion->tenant_id)->toBe($municipalidad->id)
        ->and($invitacion->email)->toBe('rosa.huaman@muni-huamanga.pe')
        ->and(abs($invitacion->vence_en->diffInSeconds($esperado)))->toBeLessThan(60);

    Notification::assertSentOnDemand(
        InvitacionRecibida::class,
        fn (InvitacionRecibida $notificacion, array $canales, object $notificable): bool => $notificable->routes['mail'] === 'rosa.huaman@muni-huamanga.pe'
            && $notificacion->tenantId === $municipalidad->id,
    );

    // El RRHH de la nueva municipalidad ve ambas auditorías: llevan su tenant_id, no nulo.
    $acciones = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => Auditoria::query()->whereIn('accion', ['municipalidad.registrada', 'invitacion.emitida'])->get(),
    );
    expect($acciones->pluck('accion')->sort()->values()->all())->toBe(['invitacion.emitida', 'municipalidad.registrada'])
        ->and($acciones->pluck('tenant_id')->unique()->all())->toBe([$municipalidad->id]);

    app(MunicipalidadActual::class)->establecer($municipalidad);
    expect(Auditoria::query()->pluck('accion')->sort()->values()->all())->toBe(['invitacion.emitida', 'municipalidad.plan_cambiado', 'municipalidad.registrada']);
});

test('un RUC o un identificador corto repetidos dan 422 en su campo y no crean filas', function (string $campo) {
    Notification::fake();
    $existente = Municipalidad::factory()->create(['slug' => 'ya-existe']);
    $datos = datosDeAltaDeMunicipalidad([$campo => $existente->{$campo}]);

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.municipalidades.create'))
        ->post(route('admin.municipalidades.store'), $datos)
        ->assertSessionHasErrors($campo);

    expect(Municipalidad::query()->count())->toBe(1)
        ->and(invitacionesDeTodas())->toHaveCount(0);
    Notification::assertNothingSent();
})->with(['ruc', 'slug']);

test('un correo con invitación pendiente vigente en otra municipalidad da 422 en admin_email', function () {
    Notification::fake();
    $otra = Municipalidad::factory()->create();
    app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => Invitacion::factory()->create([
            'tenant_id' => $otra->id,
            'email' => 'rosa.huaman@muni-huamanga.pe',
        ]),
    );

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.municipalidades.create'))
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad())
        ->assertSessionHasErrors('admin_email');

    expect(Municipalidad::query()->count())->toBe(1);
});

test('un ubigeo cuya provincia no está en el catálogo del INEI da 422 en ubigeo y no crea filas', function () {
    Notification::fake();

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.municipalidades.create'))
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad(['ubigeo' => '059901']))
        ->assertSessionHasErrors(['ubigeo' => 'La provincia del ubigeo no está en el catálogo del INEI.']);

    expect(Municipalidad::query()->count())->toBe(0)
        ->and(invitacionesDeTodas())->toHaveCount(0);
    Notification::assertNothingSent();
});

test('el personal de RRHH y los postulantes no pueden registrar municipalidades', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): User => User::factory()->rrhh($municipalidad)->conDobleFactor()->create(),
    );

    $this->actingAs($rrhh)
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad())
        ->assertForbidden();

    $this->actingAs(crearUsuarioGlobal())
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad())
        ->assertForbidden();

    expect(Municipalidad::query()->count())->toBe(1);
});

test('un Súper Admin sin doble factor es llevado a configurarlo', function () {
    $this->actingAs(crearUsuarioGlobal(User::factory()->superAdmin()))
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad())
        ->assertRedirect(route('security.edit'));

    expect(Municipalidad::query()->count())->toBe(0);
});
