<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\Postulante;
use App\Models\Reclamo;
use App\Notifications\ReclamoResuelto;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T595: ReclamoResuelto y su despacho en ResolverReclamo. Avisa a quien reclamó
// con el número, la etapa y el sentido, nunca con la respuesta (FR-004, R-121).

beforeEach(function () {
    Storage::fake('archivos');
    Notification::fake();

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    [$acta, $this->apto, $this->noApto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    $this->publicacion = publicarCurricular($this->convocatoria, $this->rrhh, $acta);
    abrirElPlazoDeReclamos($this->publicacion);
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
    presentarReclamoComo($this->apto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
});

/**
 * Asunto y líneas del único aviso de reclamo resuelto que recibió el postulante.
 */
function textoDelAvisoDeReclamo(Postulante $postulante): string
{
    $aviso = Notification::sent($postulante->user, ReclamoResuelto::class)->sole();
    $correo = $aviso->toMail($postulante->user);

    return implode("\n", [$correo->subject, ...$correo->introLines, ...$correo->outroLines]);
}

test('resolver «fundado» o «infundado» avisa una vez a quien reclamó, con el número, la etapa y el sentido, sin la respuesta', function () {
    $fundado = reclamoDe($this->publicacion, $this->noApto);
    $infundado = reclamoDe($this->publicacion, $this->apto);

    resolverReclamoComo($this->vocal, $this->convocatoria, $fundado, ['estado' => 'fundado', 'respuesta' => 'Respuesta reservada del comité para el reclamo fundado.'])->assertSessionHasNoErrors();
    resolverReclamoComo($this->vocal, $this->convocatoria, $infundado, ['estado' => 'infundado', 'respuesta' => 'Respuesta reservada del comité para el reclamo infundado.'])->assertSessionHasNoErrors();

    Notification::assertSentToTimes($this->noApto->user, ReclamoResuelto::class, 1);
    Notification::assertSentToTimes($this->apto->user, ReclamoResuelto::class, 1);
    Notification::assertSentTo($this->noApto->user, ReclamoResuelto::class, fn (ReclamoResuelto $aviso): bool => $aviso->reclamoId === $fundado->id
        && $aviso->tenantId === $this->municipalidad->id
        && $aviso->postulacionId === $fundado->postulacion_id);

    expect(textoDelAvisoDeReclamo($this->noApto))
        ->toContain("Reclamo resuelto · {$this->convocatoria->codigo}")
        ->toContain($fundado->numeroVisible())
        ->toContain('Evaluación curricular')
        ->toContain('fundado')
        ->not->toContain('infundado')
        ->not->toContain('Respuesta reservada');

    expect(textoDelAvisoDeReclamo($this->apto))
        ->toContain($infundado->numeroVisible())
        ->toContain('infundado')
        ->not->toContain('Respuesta reservada');
});

test('un segundo intento de resolver el mismo reclamo no avisa de nuevo', function () {
    $reclamo = reclamoDe($this->publicacion, $this->noApto);

    resolverReclamoComo($this->vocal, $this->convocatoria, $reclamo)->assertSessionHasNoErrors();
    resolverReclamoComo($this->rrhh, $this->convocatoria, $reclamo, ['estado' => 'infundado', 'respuesta' => 'Otra respuesta.'])->assertSessionHasErrors('estado');

    expect(consultarSinAislamiento(fn (): string => Reclamo::query()->whereKey($reclamo->id)->value('estado')->value))->toBe('fundado');
    Notification::assertSentToTimes($this->noApto->user, ReclamoResuelto::class, 1);
    Notification::assertNotSentTo($this->apto->user, ReclamoResuelto::class);
});
