<?php

use App\Models\CambioCorreo;
use App\Models\Postulante;
use App\Models\User;
use App\Notifications\CorreoAnteriorCambiado;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

/**
 * Cambio de correo con un token conocido; el vencimiento se fija con la hora de la BD.
 */
function cambioDeCorreo(User $cuenta, string $token, string $emailNuevo, int $minutosParaVencer = 60): CambioCorreo
{
    return CambioCorreo::factory()->for($cuenta)->create([
        'email_nuevo' => $emailNuevo,
        'token_hash' => hash('sha256', $token),
        'vence_en' => app(RelojDeBaseDeDatos::class)->ahora()->addMinutes($minutosParaVencer),
    ]);
}

function correoActual(User $cuenta): ?string
{
    return consultarSinAislamiento(fn (): ?string => User::query()->whereKey($cuenta->id)->value('email'));
}

beforeEach(function () {
    Notification::fake();
});

test('solicitar el cambio no modifica users.email hasta confirmarlo', function () {
    $cuenta = crearPostulante(User::factory()->state(['email' => 'anterior@correo.pe']))->user;

    $this->actingAs($cuenta)->post('/postulante/perfil/correo', ['email' => 'nuevo@correo.pe'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(correoActual($cuenta))->toBe('anterior@correo.pe')
        ->and(CambioCorreo::query()->where('user_id', $cuenta->id)->sole()->email_nuevo)->toBe('nuevo@correo.pe');
});

test('solicitar un correo que ya usa otra cuenta responde 422', function () {
    crearPostulante(User::factory()->state(['email' => 'ocupado@correo.pe']));
    $cuenta = crearPostulante()->user;

    $this->actingAs($cuenta)->postJson('/postulante/perfil/correo', ['email' => 'ocupado@correo.pe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(CambioCorreo::query()->count())->toBe(0);
});

test('confirmar con un token vigente actualiza el correo, lo marca verificado y avisa al correo anterior', function () {
    $cuenta = crearPostulante(User::factory()->unverified()->state(['email' => 'anterior@correo.pe']))->user;
    $cambio = cambioDeCorreo($cuenta, 'token-vigente', 'nuevo@correo.pe');

    $antes = app(RelojDeBaseDeDatos::class)->ahora();
    $this->actingAs($cuenta)->get('/postulante/perfil/correo/token-vigente')->assertRedirect();
    $despues = app(RelojDeBaseDeDatos::class)->ahora();

    $actualizada = consultarSinAislamiento(fn (): User => User::query()->findOrFail($cuenta->id));

    expect($actualizada->email)->toBe('nuevo@correo.pe')
        ->and($actualizada->email_verified_at?->betweenIncluded($antes->startOfSecond(), $despues->addSecond()))->toBeTrue()
        ->and($cambio->fresh()->confirmado_en)->not->toBeNull();
    Notification::assertSentOnDemand(
        CorreoAnteriorCambiado::class,
        fn (CorreoAnteriorCambiado $notificacion, array $canales, AnonymousNotifiable $destino): bool => $destino->routes['mail'] === 'anterior@correo.pe',
    );
});

test('un token vencido se rechaza y el correo no cambia', function () {
    $cuenta = crearPostulante(User::factory()->state(['email' => 'anterior@correo.pe']))->user;
    $cambio = cambioDeCorreo($cuenta, 'token-vencido', 'nuevo@correo.pe', minutosParaVencer: -1);

    $this->actingAs($cuenta)->get('/postulante/perfil/correo/token-vencido');

    expect(correoActual($cuenta))->toBe('anterior@correo.pe')
        ->and($cambio->fresh()->confirmado_en)->toBeNull();
    Notification::assertNothingSent();
});

test('el token de otra cuenta se rechaza y ninguno de los dos correos cambia', function () {
    $duenio = crearPostulante(User::factory()->state(['email' => 'duenio@correo.pe']))->user;
    $otra = crearPostulante(User::factory()->state(['email' => 'otra@correo.pe']))->user;
    $cambio = cambioDeCorreo($duenio, 'token-ajeno', 'nuevo@correo.pe');

    $this->actingAs($otra)->get('/postulante/perfil/correo/token-ajeno');

    expect(correoActual($duenio))->toBe('duenio@correo.pe')
        ->and(correoActual($otra))->toBe('otra@correo.pe')
        ->and($cambio->fresh()->confirmado_en)->toBeNull();
    Notification::assertNothingSent();
});

test('el perfil solo permite cambiar el celular: DNI, nombres y fecha de nacimiento no cambian', function () {
    $postulante = crearPostulante(datos: [
        'dni' => '45678912',
        'nombres' => 'María Quispe Huamán',
        'fecha_nacimiento' => '1995-05-10',
        'celular' => '911111111',
    ]);

    $this->actingAs($postulante->user)->patch('/postulante/perfil', [
        'celular' => '922222222',
        'dni' => '87654321',
        'nombres' => 'Otro Nombre',
        'fecha_nacimiento' => '1980-01-01',
    ])->assertRedirect();

    $actual = Postulante::query()->findOrFail($postulante->id);

    expect($actual->celular)->toBe('922222222')
        ->and($actual->dni)->toBe('45678912')
        ->and($actual->nombres)->toBe('María Quispe Huamán')
        ->and($actual->fecha_nacimiento->toDateString())->toBe('1995-05-10');
});
