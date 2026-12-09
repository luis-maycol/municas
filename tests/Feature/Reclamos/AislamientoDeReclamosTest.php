<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

// Aislamiento de los reclamos (FR-037, SC-007): un reclamo de otra municipalidad o de otro
// postulante da 404, y la Policy deja presentar y ver solo al dueño con la cuenta activa.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    [$acta, $this->apto, $this->noApto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    $this->publicacion = publicarCurricular($this->convocatoria, $this->rrhh, $acta);
    abrirElPlazoDeReclamos($this->publicacion);
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
    $this->reclamo = reclamoDe($this->publicacion, $this->noApto);
    $this->postulacion = consultarSinAislamiento(fn (): Postulacion => Postulacion::query()->with(['postulante', 'convocatoria'])->where('postulante_id', $this->noApto->id)->firstOrFail());

    $this->ajena = Municipalidad::factory()->create();
    $this->convocatoriaAjena = convocatoriaEnEvaluacion($this->ajena);
    $this->rrhhAjeno = miembroDelPanel($this->convocatoriaAjena, Rol::Rrhh, CargoComite::Presidente);
    $this->vocalAjeno = miembroDelPanel($this->convocatoriaAjena);
});

/**
 * Habilidad de la Policy para esa cuenta, con la postulación o el reclamo cargados sin aislamiento.
 */
function permitido(User $usuario, string $habilidad, mixed $argumento): bool
{
    return app(MunicipalidadActual::class)->sinAislamiento(fn (): bool => Gate::forUser($usuario)->allows($habilidad, $habilidad === 'ver' ? $argumento : [Reclamo::class, $argumento]));
}

test('presentar y ver son solo del dueño con la cuenta activa', function () {
    $otro = crearPostulante();
    $reclamo = consultarSinAislamiento(fn (): Reclamo => Reclamo::query()->with('postulacion.postulante')->findOrFail($this->reclamo->id));

    expect(permitido($this->noApto->user, 'presentar', $this->postulacion))->toBeTrue()
        ->and(permitido($otro->user, 'presentar', $this->postulacion))->toBeFalse()
        ->and(permitido($this->vocal, 'presentar', $this->postulacion))->toBeFalse()
        ->and(permitido($this->noApto->user, 'ver', $reclamo))->toBeTrue()
        ->and(permitido($otro->user, 'ver', $reclamo))->toBeFalse()
        ->and(permitido($this->rrhh, 'ver', $reclamo))->toBeFalse();

    enContextoGlobal(fn () => User::query()->whereKey($this->noApto->user->id)->update(['desactivado_en' => horaDeLaBd()]));
    $desactivado = consultarSinAislamiento(fn (): User => User::query()->findOrFail($this->noApto->user->id));

    expect(permitido($desactivado, 'presentar', $this->postulacion))->toBeFalse()
        ->and(permitido($desactivado, 'ver', $reclamo))->toBeFalse();
});

test('el personal de otra municipalidad recibe 404 en las rutas de reclamos, con cualquiera de los dos identificadores', function () {
    $listar = fn (User $usuario, string $slug, int $convocatoria) => $this->actingAs($usuario)->get(route('seleccion.reclamos.index', [$slug, $convocatoria]));
    $resolver = fn (User $usuario, string $slug, int $convocatoria, int $reclamo) => $this->actingAs($usuario)->put(route('seleccion.reclamos.update', [$slug, $convocatoria, $reclamo]), ['estado' => 'fundado', 'respuesta' => 'Respuesta.']);

    app(MunicipalidadActual::class)->limpiar();
    $listar($this->rrhhAjeno, $this->municipalidad->slug, $this->convocatoria->id)->assertNotFound();
    app(MunicipalidadActual::class)->limpiar();
    $listar($this->rrhhAjeno, $this->ajena->slug, $this->convocatoria->id)->assertNotFound();
    app(MunicipalidadActual::class)->limpiar();
    $resolver($this->vocalAjeno, $this->municipalidad->slug, $this->convocatoria->id, $this->reclamo->id)->assertNotFound();
    app(MunicipalidadActual::class)->limpiar();
    // Con la municipalidad y la convocatoria propias, el reclamo de la ajena tampoco existe.
    $resolver($this->vocalAjeno, $this->ajena->slug, $this->convocatoriaAjena->id, $this->reclamo->id)->assertNotFound();

    expect(reclamoDe($this->publicacion, $this->noApto)->estado->value)->toBe('presentado');
});

test('un reclamo de otra convocatoria de la misma municipalidad responde 404 con scopeBindings', function () {
    $otraConvocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $miembro = miembroDelPanel($otraConvocatoria);

    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($miembro)->put(route('seleccion.reclamos.update', [$this->municipalidad->slug, $otraConvocatoria->id, $this->reclamo->id]), ['estado' => 'fundado', 'respuesta' => 'Respuesta.'])->assertNotFound();

    expect(reclamoDe($this->publicacion, $this->noApto)->estado->value)->toBe('presentado');
});

test('el postulante de otra municipalidad o sin postulación recibe 404 al reclamar y no crea nada', function () {
    $otro = crearPostulante();

    presentarReclamoComo($otro, $this->convocatoria, $this->publicacion)->assertNotFound();

    // Bajo otra municipalidad la misma dirección no existe para el dueño.
    $url = route('postulacion.reclamos.store', [$this->ajena->slug, $this->convocatoria->id]);
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($this->noApto->user)->post($url, ['publicacion_id' => $this->publicacion->id, 'texto' => 'Texto.'])->assertNotFound();

    expect(consultarSinAislamiento(fn (): int => Reclamo::query()->count()))->toBe(1);
});

test('el postulante no alcanza una publicación de otra convocatoria con el id de la suya', function () {
    $otra = convocatoriaEnEvaluacion($this->municipalidad);
    $publicacionAjena = enContextoGlobal(fn () => Publicacion::factory()->de($otra)->conPlazo(horaDeLaBd()->subHour(), horaDeLaBd()->addHour())->create());

    presentarReclamoComo($this->apto, $this->convocatoria, $publicacionAjena)->assertSessionHasErrors('publicacion_id');

    expect(reclamoDe($this->publicacion, $this->apto))->toBeNull();
});
