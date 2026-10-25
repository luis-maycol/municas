<?php

use App\Actions\Invitaciones\EmitirInvitacion;
use App\Enums\Rol;
use App\Http\Middleware\ExpirarSesionPorInactividad;
use App\Models\Municipalidad;
use App\Models\User;
use App\Notifications\InvitacionRecibida;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

dataset('longitudes_de_contrasena', [
    '11 caracteres se rechaza' => [11, false],
    '12 caracteres se acepta' => [12, true],
]);

/**
 * Token en claro de una invitación recién emitida: solo lo conoce la notificación.
 */
function tokenDeInvitacionNueva(): string
{
    Notification::fake();
    app(MunicipalidadActual::class)->sinAislamiento(
        fn () => app(EmitirInvitacion::class)->ejecutar(Municipalidad::factory()->create(), 'luz.ramos@muni-ejemplo.pe', 'Luz Ramos', Rol::Evaluador),
    );

    $token = '';
    Notification::assertSentOnDemand(InvitacionRecibida::class, function (InvitacionRecibida $aviso) use (&$token): bool {
        $token = $aviso->token;

        return true;
    });

    return $token;
}

/**
 * Sesión cuya última actividad ocurrió hace `$minutos` minutos, con el reloj de la petición
 * (REQUEST_TIME) que usa el middleware.
 *
 * @return array<string, int>
 */
function inactivaDesdeHace(int $minutos): array
{
    return [ExpirarSesionPorInactividad::CLAVE_DE_SESION => time() - $minutos * 60];
}

test('el registro exige al menos 12 caracteres', function (int $longitud, bool $aceptada) {
    $clave = str_repeat('a', $longitud);

    $respuesta = $this->post(route('register.store'), datosDeRegistro(['password' => $clave, 'password_confirmation' => $clave]));

    $aceptada ? $respuesta->assertSessionHasNoErrors() : $respuesta->assertSessionHasErrors('password');
})->with('longitudes_de_contrasena');

test('la aceptación de una invitación exige al menos 12 caracteres', function (int $longitud, bool $aceptada) {
    $clave = str_repeat('a', $longitud);

    $respuesta = $this->post(route('invitaciones.store', tokenDeInvitacionNueva()), ['password' => $clave, 'password_confirmation' => $clave]);

    $aceptada ? $respuesta->assertSessionHasNoErrors() : $respuesta->assertSessionHasErrors('password');
})->with('longitudes_de_contrasena');

test('el restablecimiento de contraseña exige al menos 12 caracteres', function (int $longitud, bool $aceptada) {
    $cuenta = crearPostulante()->user;
    $clave = str_repeat('a', $longitud);
    $token = consultarSinAislamiento(fn (): string => Password::broker()->createToken($cuenta));

    $respuesta = $this->post(route('password.update'), [
        'token' => $token,
        'email' => $cuenta->email,
        'password' => $clave,
        'password_confirmation' => $clave,
    ]);

    $aceptada ? $respuesta->assertSessionHasNoErrors() : $respuesta->assertSessionHasErrors('password');
})->with('longitudes_de_contrasena');

test('el personal sigue dentro a los 59 minutos de inactividad y a los 61 debe iniciar sesión de nuevo', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());

    $this->actingAs($rrhh)->withSession(inactivaDesdeHace(59))
        ->get(route('rrhh.usuarios.index', $municipalidad))
        ->assertOk();

    $this->actingAs($rrhh)->withSession(inactivaDesdeHace(61))
        ->get(route('rrhh.usuarios.index', $municipalidad))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status');
    $this->assertGuest();
});

test('el Súper Admin inactivo 61 minutos debe iniciar sesión de nuevo', function () {
    $this->actingAs(superAdminConDobleFactor())->withSession(inactivaDesdeHace(61))
        ->get(route('admin.municipalidades.index'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('el postulante inactivo 119 minutos sigue dentro y a los 121 debe iniciar sesión de nuevo', function () {
    $cuenta = crearPostulante()->user;

    $this->actingAs($cuenta)->withSession(inactivaDesdeHace(119))
        ->get(route('postulante.perfil.show'))
        ->assertOk();

    $this->actingAs($cuenta)->withSession(inactivaDesdeHace(121))
        ->get(route('postulante.perfil.show'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status');
    $this->assertGuest();
});

test('cada petición renueva la marca de actividad en la sesión', function () {
    $cuenta = crearPostulante()->user;

    $this->actingAs($cuenta)->withSession(inactivaDesdeHace(100))
        ->get(route('postulante.perfil.show'))
        ->assertOk()
        ->assertSessionHas(ExpirarSesionPorInactividad::CLAVE_DE_SESION, fn (int $marca): bool => $marca >= time() - 5);
});
