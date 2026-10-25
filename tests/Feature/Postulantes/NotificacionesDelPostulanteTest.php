<?php

use App\Notifications\CorreccionIdentidadResuelta;
use App\Notifications\CorreoAnteriorCambiado;
use App\Notifications\EliminacionCuentaResuelta;
use App\Notifications\ValidacionCorreccionIdentidad;
use App\Notifications\VerificarCorreoNuevo;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;

function textoDelCorreo(MailMessage $correo): string
{
    return implode("\n", [$correo->subject, ...$correo->introLines, ...$correo->outroLines]);
}

test('las notificaciones del postulante declaran contexto global, porque su cuenta no tiene municipalidad', function (object $notificacion) {
    expect($notificacion->tenantId)->toBeNull()
        ->and($notificacion->contextoGlobal)->toBeTrue();
})->with([
    'CorreoAnteriorCambiado' => fn () => new CorreoAnteriorCambiado,
    'ValidacionCorreccionIdentidad' => fn () => new ValidacionCorreccionIdentidad('nombres y apellidos', 'María Quispe', '¿Confirma?'),
    'CorreccionIdentidadResuelta' => fn () => new CorreccionIdentidadResuelta('DNI', true, null),
    'EliminacionCuentaResuelta' => fn () => new EliminacionCuentaResuelta(true, null),
]);

test('la validación por correo incluye el dato, el valor solicitado y la consulta del Súper Admin', function () {
    $texto = textoDelCorreo((new ValidacionCorreccionIdentidad('nombres y apellidos', 'María Quispe Huamani', '¿Confirma su segundo apellido?'))
        ->toMail(new AnonymousNotifiable));

    expect($texto)->toContain('nombres y apellidos')
        ->toContain('María Quispe Huamani')
        ->toContain('¿Confirma su segundo apellido?')
        ->toContain('Responde a este correo');
});

test('el resultado de una corrección dice si se aprobó e incluye la observación', function () {
    $rechazada = textoDelCorreo((new CorreccionIdentidadResuelta('DNI', false, 'No coincide con RENIEC.'))->toMail(new AnonymousNotifiable));
    $aprobada = textoDelCorreo((new CorreccionIdentidadResuelta('DNI', true, null))->toMail(new AnonymousNotifiable));

    expect($rechazada)->toContain('no procede')->toContain('No coincide con RENIEC.')
        ->and($aprobada)->toContain('corregido')->not->toContain('Observación');
});

test('el resultado de una eliminación aprobada avisa que la cuenta quedó anonimizada', function () {
    $aprobada = textoDelCorreo((new EliminacionCuentaResuelta(true, null))->toMail(new AnonymousNotifiable));
    $rechazada = textoDelCorreo((new EliminacionCuentaResuelta(false, 'Tiene un reclamo en trámite.'))->toMail(new AnonymousNotifiable));

    expect($aprobada)->toContain('anonimizada')
        ->and($rechazada)->toContain('no procede')->toContain('Tiene un reclamo en trámite.');
});

test('el enlace para confirmar el correo nuevo lleva el token y su vigencia', function () {
    $correo = (new VerificarCorreoNuevo('token-de-prueba', 60))->toMail(new AnonymousNotifiable);

    expect($correo->actionUrl)->toBe(route('postulante.perfil.correo.confirmar', ['token' => 'token-de-prueba']))
        ->and(textoDelCorreo($correo))->toContain('60 minutos');
});
