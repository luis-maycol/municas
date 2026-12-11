<?php

use App\Models\Municipalidad;
use App\Notifications\PostulacionRecibida;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T593: PostulacionRecibida y su despacho en ConfirmarPostulacion. Solo el
// primer envío confirmado avisa; una confirmación repetida, una corrección, un reenvío tras retirar
// o un envío fuera de plazo no (FR-001, FR-008, R-120).

beforeEach(function () {
    Storage::fake('archivos');
    Notification::fake();

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaAbierta($this->municipalidad);
    $this->postulante = crearPostulante();
    $this->postulacion = borradorCompletoDe($this->postulante, puestoDe($this->convocatoria));
});

test('el primer envío confirmado avisa una vez al postulante, con su municipalidad y su postulación', function () {
    enviarPostulacion($this->postulante, $this->convocatoria, $this->postulacion->revision)->assertSessionHasNoErrors();

    Notification::assertSentToTimes($this->postulante->user, PostulacionRecibida::class, 1);
    Notification::assertSentTo(
        $this->postulante->user,
        PostulacionRecibida::class,
        fn (PostulacionRecibida $aviso): bool => $aviso->tenantId === $this->municipalidad->id && $aviso->postulacionId === $this->postulacion->id,
    );
});

test('repetir la confirmación de la misma revisión no avisa de nuevo', function () {
    enviarPostulacion($this->postulante, $this->convocatoria, $this->postulacion->revision)->assertSessionHasNoErrors();
    enviarPostulacion($this->postulante, $this->convocatoria, $this->postulacion->revision)->assertSessionHasNoErrors();

    Notification::assertSentToTimes($this->postulante->user, PostulacionRecibida::class, 1);
});

test('una corrección y un reenvío tras retirar no avisan de nuevo', function () {
    enviarPostulacion($this->postulante, $this->convocatoria, $this->postulacion->revision)->assertSessionHasNoErrors();

    // Corrección: el postulante edita el borrador ya enviado y lo vuelve a enviar (versión 2).
    $requisito = enContextoGlobal(fn () => $this->postulacion->puesto->requisitos()->orderBy('id')->firstOrFail());
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($this->postulante->user)->patch(
        rutaDePostulacion('requisitos.update', $this->convocatoria, ['requisito' => $requisito->id]),
        ['declaracion' => 'Texto corregido.', 'formaciones' => [], 'experiencias' => [], 'revision' => postulacionDe($this->postulante, $this->convocatoria)->revision],
    )->assertSessionHasNoErrors();
    enviarPostulacion($this->postulante, $this->convocatoria, postulacionDe($this->postulante, $this->convocatoria)->revision)->assertSessionHasNoErrors();

    // Reenvío tras retirar (versión 3).
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($this->postulante->user)->post(rutaDePostulacion('retiro.store', $this->convocatoria), ['confirmacion' => true])->assertSessionHasNoErrors();
    enviarPostulacion($this->postulante, $this->convocatoria, postulacionDe($this->postulante, $this->convocatoria)->revision)->assertSessionHasNoErrors();

    expect(versionesDe($this->postulacion))->toHaveCount(3);
    Notification::assertSentToTimes($this->postulante->user, PostulacionRecibida::class, 1);
});

test('un envío rechazado por plazo no avisa', function () {
    $convocatoria = convocatoriaAbierta($this->municipalidad, horaDeLaBd());
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasErrors('plazo');

    Notification::assertNotSentTo($postulante->user, PostulacionRecibida::class);
});
