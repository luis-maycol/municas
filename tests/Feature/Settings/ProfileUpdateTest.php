<?php

use App\Models\Municipalidad;
use App\Models\User;
use App\Services\Auditor;
use Illuminate\Support\Facades\Route;

test('profile page is displayed', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

// T461: nadie borra su cuenta desde el perfil del starter kit (al personal le daba un error 500
// por las claves foráneas de su historial). El personal se da de baja desactivándolo desde el
// panel (FR-009) y el postulante pide la eliminación desde su propio perfil (FR-019).
test('la ruta para borrar la propia cuenta ya no existe', function (Closure $cuenta) {
    $user = $cuenta();

    $this->actingAs($user)
        ->delete('/settings/profile', ['password' => 'password'])
        ->assertMethodNotAllowed();

    expect(Route::has('profile.destroy'))->toBeFalse()
        ->and(consultarSinAislamiento(fn (): bool => User::query()->whereKey($user->id)->exists()))->toBeTrue();
    $this->assertAuthenticated();
})->with([
    'Súper Admin' => [fn () => superAdminConDobleFactor()],
    'RRHH' => [fn () => rrhhDeConvocatorias(Municipalidad::factory()->create())],
    'postulante' => [fn () => crearPostulante()->user],
]);

test('una cuenta del personal con historial se da de baja desactivándola desde el panel', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = rrhhDeConvocatorias($municipalidad);
    $otro = rrhhDeConvocatorias($municipalidad);
    enContextoGlobal(fn () => app(Auditor::class)->registrar('usuario.reactivado', $otro, [], $municipalidad->id, actor: $otro));

    $this->actingAs($rrhh)
        ->post(route('rrhh.usuarios.desactivar', [$municipalidad->slug, $otro->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(consultarSinAislamiento(fn (): ?User => User::query()->find($otro->id))?->desactivado_en)->not->toBeNull();
});

test('al postulante el perfil del starter kit lo lleva a su propio perfil', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)
        ->get(route('profile.edit'))
        ->assertRedirect(route('postulante.perfil.show'));
});

test('el postulante no cambia su nombre ni su correo desde el perfil del starter kit', function () {
    $postulante = crearPostulante();
    $cuenta = $postulante->user;

    $this->actingAs($cuenta)
        ->patch(route('profile.update'), [
            'name' => 'Otro Nombre',
            'email' => 'otro@correo.pe',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('postulante.perfil.show'));

    $cuenta->refresh();

    expect($cuenta->name)->not->toBe('Otro Nombre');
    expect($cuenta->email)->not->toBe('otro@correo.pe');
    expect($cuenta->email_verified_at)->not->toBeNull();
});
