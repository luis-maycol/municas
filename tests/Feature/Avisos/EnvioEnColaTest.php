<?php

use App\Models\AvisoEnviado;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Notifications\PostulacionRecibida;
use App\Services\CuentasDePostulantes;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\SentMessage;

// El aviso real, sin Notification::fake(), pasa por la cola (`sync`, que serializa y deserializa
// el job) con una municipalidad fijada: la cuenta del postulante se restaura sin el Global Scope
// de User (`newQueryForRestoration`), el correo sale por el transporte `array` y la fila de
// `avisos_enviados` queda marcada (R-119, R-130).

/**
 * Correos que entregó el transporte `array` de las pruebas.
 *
 * @return list<SentMessage>
 */
function correosEntregados(): array
{
    return array_values(iterator_to_array(Mail::mailer('array')->getSymfonyTransport()->messages()));
}

/**
 * Destinatarios del correo entregado.
 *
 * @return list<string>
 */
function destinatariosDe(SentMessage $correo): array
{
    return array_map(fn ($direccion): string => $direccion->getAddress(), $correo->getEnvelope()->getRecipients());
}

test('con la municipalidad fijada, el job real del aviso restaura la cuenta global, envía el correo y marca la fila', function () {
    $municipalidad = Municipalidad::factory()->create();
    $postulacion = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->enviada()->create(['tenant_id' => $municipalidad->id]));
    $correo = consultarSinAislamiento(fn (): string => (string) $postulacion->postulante()->firstOrFail()->user()->firstOrFail()->email);

    app(MunicipalidadActual::class)->establecer($municipalidad);
    $leida = Postulacion::query()->findOrFail($postulacion->id);
    $cuenta = app(CuentasDePostulantes::class)->cuentaDe($leida);

    expect($cuenta)->toBeInstanceOf(User::class);

    $cuenta->notify(new PostulacionRecibida($municipalidad->id, $postulacion->id));

    $entregados = correosEntregados();
    $fila = consultarSinAislamiento(fn (): AvisoEnviado => AvisoEnviado::query()->where('postulacion_id', $postulacion->id)->sole());

    expect($entregados)->toHaveCount(1)
        ->and(destinatariosDe($entregados[0]))->toBe([$correo])
        ->and($entregados[0]->getOriginalMessage()->getSubject())->toStartWith('Postulación recibida · ')
        ->and($fila->tenant_id)->toBe($municipalidad->id)
        ->and($fila->enviado_en)->not->toBeNull();
});

test('el primer envío por la ruta HTTP, sin fakes, entrega el correo «Postulación recibida» y marca la fila', function () {
    Storage::fake('archivos');
    $convocatoria = convocatoriaAbierta(Municipalidad::factory()->create());
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    $avisos = array_values(array_filter(correosEntregados(), fn (SentMessage $correo): bool => str_starts_with((string) $correo->getOriginalMessage()->getSubject(), 'Postulación recibida')));
    $fila = consultarSinAislamiento(fn (): AvisoEnviado => AvisoEnviado::query()->where('postulacion_id', $postulacion->id)->sole());

    expect($avisos)->toHaveCount(1)
        ->and(destinatariosDe($avisos[0]))->toBe([$postulante->user->email])
        ->and($fila->enviado_en)->not->toBeNull();
});
