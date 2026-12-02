<?php

use App\Enums\EstadoPostulacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\VersionPostulacion;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T401: ConstanciaPublicaController y la ruta portal.constancias.show
// (FR-024, FR-026, SC-008).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Postulación con la versión 1 reemplazada por la 2, de un postulante con DNI 12345678.
 *
 * @return array{0: Municipalidad, 1: Postulacion, 2: Postulante}
 */
function postulacionConDosVersiones(): array
{
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante(datos: ['dni' => '12345678', 'nombres' => 'María Quispe Huamán']);

    $postulacion = enContextoGlobal(function () use ($convocatoria, $postulante): Postulacion {
        $postulacion = Postulacion::factory()->de(puestoDe($convocatoria))->enviada()->create(['postulante_id' => $postulante->id]);
        $segunda = VersionPostulacion::factory()->de($postulacion)->create(['numero' => 2, 'revision' => 2]);
        $postulacion->forceFill(['revision' => 2, 'revision_enviada' => 2, 'ultima_version' => 2, 'version_vigente_id' => $segunda->id])->save();

        return $postulacion->refresh();
    });

    return [$municipalidad, $postulacion, $postulante];
}

function rutaDeVerificacion(string $slug, string $codigo): string
{
    app(MunicipalidadActual::class)->limpiar();

    return route('portal.constancias.show', [$slug, $codigo]);
}

test('sin sesión lista las versiones con su estado y la integridad verificada', function () {
    [$municipalidad, $postulacion] = postulacionConDosVersiones();

    $this->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('portal/constancia')
            ->where('codigo', $postulacion->codigoVisible())
            ->where('integridad', true)
            ->has('versiones', 2)
            ->where('versiones.0.numero', 2)
            ->where('versiones.0.estado', 'vigente')
            ->where('versiones.0.integridad', true)
            ->where('versiones.1.numero', 1)
            ->where('versiones.1.estado', 'reemplazada')
            ->etc());
});

test('la versión vigente de una postulación retirada aparece como retirada', function () {
    [$municipalidad, $postulacion] = postulacionConDosVersiones();
    enContextoGlobal(fn () => Postulacion::query()->whereKey($postulacion->id)->update([
        'estado' => EstadoPostulacion::Retirada,
        'revision' => 3,
        'retirada_en' => horaDeLaBd(),
    ]));

    $props = propsDeInertia($this->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo)));

    expect(array_column($props['versiones'], 'estado'))->toBe(['retirada', 'reemplazada']);
});

test('con el contenido alterado en la BD la integridad no coincide', function () {
    [$municipalidad, $postulacion] = postulacionConDosVersiones();

    enContextoGlobal(function () use ($postulacion): void {
        $version = VersionPostulacion::query()->where('postulacion_id', $postulacion->id)->where('numero', 2)->firstOrFail();
        VersionPostulacion::query()->whereKey($version->id)->update([
            'contenido' => json_encode([...$version->contenido, 'puesto' => ['id' => 1, 'cargo' => 'Otro cargo']]),
        ]);
    });

    $props = propsDeInertia($this->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo)));

    expect($props['integridad'])->toBeFalse()
        ->and($props['versiones'][0]['integridad'])->toBeFalse()
        ->and($props['versiones'][1]['integridad'])->toBeTrue();
});

test('con el identificador de otra municipalidad o un código inexistente responde 404', function () {
    [, $postulacion] = postulacionConDosVersiones();
    $otra = Municipalidad::factory()->create();
    $municipalidad = consultarSinAislamiento(fn () => Municipalidad::query()->findOrFail($postulacion->tenant_id));

    $this->get(rutaDeVerificacion($otra->slug, $postulacion->codigo))->assertNotFound();
    $this->get(rutaDeVerificacion($municipalidad->slug, 'ZZZZZZZZZZ'))->assertNotFound();
});

test('un código inexistente explica que no hay una constancia con ese código, con estado 404', function () {
    [$municipalidad] = postulacionConDosVersiones();

    $this->get(rutaDeVerificacion($municipalidad->slug, 'ZZZZZZZZZZ'))
        ->assertNotFound()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('paginaDeError.codigo', 404)
            ->where('paginaDeError.explicacion', 'No encontramos una constancia con ese código.'));
});

test('un borrador sin versiones enviadas responde 404', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulacion = enContextoGlobal(fn () => Postulacion::factory()->de(puestoDe($convocatoria))->create(['postulante_id' => crearPostulante()->id]));

    $this->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo))->assertNotFound();
});

test('las props no tienen DNI ni nombres', function () {
    [$municipalidad, $postulacion] = postulacionConDosVersiones();

    $props = json_encode(propsDeInertia($this->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo))));

    expect($props)->not->toContain('12345678')
        ->and($props)->not->toContain('****')
        ->and($props)->not->toContain('María Quispe')
        ->and($props)->not->toContain('"dni"')
        ->and($props)->not->toContain('"nombres"');
});

test('la ruta limita a 30 consultas por minuto y responde sin caché', function () {
    [$municipalidad, $postulacion] = postulacionConDosVersiones();

    $middleware = Route::getRoutes()->getByName('portal.constancias.show')?->gatherMiddleware() ?? [];
    $cabecera = (string) $this->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo))->headers->get('Cache-Control');

    expect($middleware)->toContain('throttle:30,1')
        ->and($middleware)->toContain('municipalidad')
        ->and($middleware)->toContain('leer.primary')
        ->and($cabecera)->toContain('no-store')
        ->and($cabecera)->toContain('private');
});

test('responde 200 con un postulante en sesión y 404 al personal de otra municipalidad', function () {
    [$municipalidad, $postulacion, $postulante] = postulacionConDosVersiones();
    $rrhhAjeno = rrhhDeConvocatorias(Municipalidad::factory()->create());

    $this->actingAs($postulante->user)->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo))->assertOk();
    $this->actingAs($rrhhAjeno)->get(rutaDeVerificacion($municipalidad->slug, $postulacion->codigo))->assertNotFound();
});
