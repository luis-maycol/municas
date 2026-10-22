<?php

use App\Enums\EstadoInvitacion;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;
use App\Notifications\InvitacionRecibida;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * @return Collection<int, Invitacion>
 */
function invitacionesDeLaMunicipalidad(Municipalidad $municipalidad): Collection
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => Invitacion::query()->where('tenant_id', $municipalidad->id)->orderBy('id')->get(),
    );
}

test('el Súper Admin reemite la invitación: la anterior queda reemplazada y se envía otra', function () {
    Notification::fake();
    $municipalidad = Municipalidad::factory()->create();
    app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => Invitacion::factory()->create(['tenant_id' => $municipalidad->id, 'email' => 'rosa@muni.pe']),
    );

    $this->actingAs(superAdminConDobleFactor())
        ->post(route('admin.municipalidades.invitaciones.store', $municipalidad))
        ->assertRedirect(route('admin.municipalidades.show', $municipalidad));

    $invitaciones = invitacionesDeLaMunicipalidad($municipalidad);
    expect($invitaciones->pluck('estado')->all())->toBe([EstadoInvitacion::Reemplazada, EstadoInvitacion::Pendiente])
        ->and($invitaciones->last()->email)->toBe('rosa@muni.pe');
    Notification::assertSentOnDemand(InvitacionRecibida::class);
});

test('si el administrador ya activó su cuenta no se reemite', function () {
    Notification::fake();
    $municipalidad = Municipalidad::factory()->create();
    app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => Invitacion::factory()->create(['tenant_id' => $municipalidad->id, 'estado' => EstadoInvitacion::Usada]),
    );

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.municipalidades.show', $municipalidad))
        ->post(route('admin.municipalidades.invitaciones.store', $municipalidad))
        ->assertSessionHasErrors('invitacion');

    expect(invitacionesDeLaMunicipalidad($municipalidad))->toHaveCount(1);
    Notification::assertNothingSent();
});

test('el personal de RRHH no reemite desde el panel del Súper Admin', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): User => User::factory()->rrhh($municipalidad)->conDobleFactor()->create(),
    );

    $this->actingAs($rrhh)
        ->post(route('admin.municipalidades.invitaciones.store', $municipalidad))
        ->assertForbidden();
});
