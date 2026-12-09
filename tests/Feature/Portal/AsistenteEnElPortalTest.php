<?php

use App\Enums\EstadoConvocatoria;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;

// Rojo esperado hasta T614: la prop `asistente` de PortalController (FR-015, FR-026, R-128).

test('apagado: con MUNICAS_ASISTENTE_URL vacía, las tres páginas del portal reciben la URL nula', function (?string $valor) {
    config(['municas.asistente_url' => $valor]);
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada);

    $paginas = [
        propsDelPortal(route('portal.index')),
        propsDelPortal(route('portal.municipalidad', $municipalidad->slug)),
        propsDelPortal(route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id])),
    ];

    foreach ($paginas as $props) {
        expect($props)->toHaveKey('asistente')
            ->and($props['asistente']['url'])->toBeNull();
    }
})->with([
    'nula' => [null],
    'vacía' => [''],
]);

test('encendido: cada página recibe la URL y el filtro de su municipalidad y su convocatoria', function () {
    config(['municas.asistente_url' => '/asistente/preguntar']);
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada);

    expect(propsDelPortal(route('portal.index'))['asistente'])
        ->toBe(['url' => '/asistente/preguntar', 'municipalidad' => null, 'convocatoria' => null])
        ->and(propsDelPortal(route('portal.municipalidad', $municipalidad->slug))['asistente'])
        ->toBe(['url' => '/asistente/preguntar', 'municipalidad' => $municipalidad->slug, 'convocatoria' => null])
        ->and(propsDelPortal(route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]))['asistente'])
        ->toBe(['url' => '/asistente/preguntar', 'municipalidad' => $municipalidad->slug, 'convocatoria' => $convocatoria->id]);
});

test('ninguna otra página recibe la prop del asistente', function () {
    config(['municas.asistente_url' => '/asistente/preguntar']);
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = rrhhDeConvocatorias($municipalidad);
    $postulante = crearPostulante();

    $landing = propsDelPortal(route('home'));

    app(MunicipalidadActual::class)->limpiar();
    $panel = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.convocatorias.index', $municipalidad->slug)));

    app(MunicipalidadActual::class)->limpiar();
    $misPostulaciones = propsDeInertia($this->actingAs($postulante->user)->get(route('postulante.postulaciones.index')));

    expect($landing)->not->toHaveKey('asistente')
        ->and($panel)->not->toHaveKey('asistente')
        ->and($misPostulaciones)->not->toHaveKey('asistente');
});
