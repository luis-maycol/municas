<?php

use App\Enums\EstadoConvocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RutaDeLaravel;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T357: PortalController@municipalidad y la ruta portal.municipalidad
// (US7-1 a US7-3; FR-033, R-72).

/**
 * @param  array<string, string>  $consulta
 * @return array<string, mixed>
 */
function propsDeLaMunicipalidad(Municipalidad $municipalidad, array $consulta = []): array
{
    // La consulta va aparte: un `municipalidad` en los parámetros de route() reemplazaría el slug.
    $url = route('portal.municipalidad', $municipalidad->slug);

    return propsDelPortal($consulta === [] ? $url : $url.'?'.http_build_query($consulta));
}

test('la página pública de la municipalidad muestra su razón social, logo, provincia y solo sus convocatorias no borrador', function () {
    $municipalidad = Municipalidad::factory()->create(['ubigeo' => '050101', 'razon_social' => 'Municipalidad Provincial de Huamanga']);
    $otra = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS PROPIA']);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cancelada, ['codigo' => 'CAS CANCELADA']);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Borrador, ['codigo' => 'CAS BORRADOR']);
    convocatoriaDelPortal($otra, EstadoConvocatoria::Publicada, ['codigo' => 'CAS AJENA']);
    app(MunicipalidadActual::class)->limpiar();

    $this->get(route('portal.municipalidad', $municipalidad->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('portal/municipalidad', false)
            ->where('municipalidad', [
                'slug' => $municipalidad->slug,
                'razon_social' => 'Municipalidad Provincial de Huamanga',
                'logo_url' => null,
                'estado' => 'activa',
                'estado_etiqueta' => 'Activa',
                'provincia' => ['codigo' => '0501', 'nombre' => 'HUAMANGA'],
            ])
            ->has('hora_servidor')
        );

    expect(array_column(propsDeLaMunicipalidad($municipalidad)['convocatorias']['data'], 'codigo'))
        ->toEqualCanonicalizing(['CAS PROPIA', 'CAS CANCELADA']);
});

test('los filtros funcionan sin el de municipalidad, que no se ofrece ni se puede forzar', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, ['codigo' => 'CAS TECNICO', ...plazosDePostulacion($ahora->subDay(), $ahora->addDays(3))], ['Técnico en informática']);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS CHOFER'], ['Chofer']);
    convocatoriaDelPortal($otra, EstadoConvocatoria::EnPostulacion, ['codigo' => 'CAS AJENA', ...plazosDePostulacion($ahora->subDay(), $ahora->addDays(3))], ['Técnico en informática']);

    $props = propsDeLaMunicipalidad($municipalidad, ['estado' => 'en_postulacion', 'cargo' => 'tecnico', 'municipalidad' => $otra->slug]);

    expect(array_column($props['convocatorias']['data'], 'codigo'))->toBe(['CAS TECNICO'])
        ->and($props['filtros'])->toBe(['municipalidad' => null, 'provincia' => null, 'estado' => 'en_postulacion', 'cargo' => 'tecnico'])
        ->and($props['opciones']['municipalidades'])->toBe([])
        ->and($props['convocatorias']['next_page_url'])->toBeNull()
        ->and(array_column($props['opciones']['estados'], 'valor'))->toContain('en_postulacion');
});

test('la paginación de la página de la municipalidad conserva su dirección y los filtros', function () {
    $municipalidad = Municipalidad::factory()->create();
    foreach (range(1, 21) as $numero) {
        convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => sprintf('CAS %03d', $numero)]);
    }

    $props = propsDeLaMunicipalidad($municipalidad, ['cargo' => 'asistente']);

    expect($props['convocatorias']['data'])->toHaveCount(20)
        ->and($props['convocatorias']['next_page_url'])->toContain('/'.$municipalidad->slug.'?')->toContain('cargo=asistente')->toContain('page=2');
});

test('una municipalidad sin convocatorias publicadas también tiene su página', function () {
    $municipalidad = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Borrador);

    $props = propsDeLaMunicipalidad($municipalidad);

    expect($props['municipalidad']['slug'])->toBe($municipalidad->slug)
        ->and($props['convocatorias']['data'])->toBe([]);
});

test('una municipalidad suspendida o de baja se muestra con su estado para el aviso', function (string $estado) {
    $municipalidad = Municipalidad::factory()->{$estado}()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS VISIBLE']);

    $props = propsDeLaMunicipalidad($municipalidad);

    expect($props['municipalidad']['estado'])->toBe($municipalidad->estado->value)
        ->and($props['municipalidad']['estado_etiqueta'])->toBe($municipalidad->estado->etiqueta())
        ->and(array_column($props['convocatorias']['data'], 'codigo'))->toBe(['CAS VISIBLE']);
})->with(['suspendida', 'deBaja']);

test('un identificador que no existe responde 404', function () {
    app(MunicipalidadActual::class)->limpiar();

    $this->get(route('portal.municipalidad', 'no-existe-esta'))->assertNotFound();
});

test('un RRHH de otra municipalidad ve la página como cualquier visitante', function () {
    $municipalidad = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS VISIBLE']);

    $this->actingAs(rrhhDeConvocatorias(Municipalidad::factory()->create()));

    expect(array_column(propsDeLaMunicipalidad($municipalidad)['convocatorias']['data'], 'codigo'))->toBe(['CAS VISIBLE']);
});

test('/{municipalidad} no captura las rutas de primer nivel', function () {
    $municipalidad = Municipalidad::factory()->create();
    app(MunicipalidadActual::class)->limpiar();

    $this->get('/convocatorias')->assertOk()->assertInertia(fn (Assert $pagina) => $pagina->component('portal/index', false));
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $pagina) => $pagina->component('auth/login', false));
    $this->get('/politica-privacidad')->assertOk()->assertInertia(fn (Assert $pagina) => $pagina->component('legal/politica-privacidad', false));
    $this->get('/'.$municipalidad->slug)->assertOk()->assertInertia(fn (Assert $pagina) => $pagina->component('portal/municipalidad', false));

    $estaticas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RutaDeLaravel $ruta): bool => in_array('GET', $ruta->methods(), true))
        ->map(fn (RutaDeLaravel $ruta): string => $ruta->uri())
        ->filter(fn (string $uri): bool => preg_match('/^[a-z0-9-]{3,40}$/', $uri) === 1)
        ->values();

    foreach ($estaticas as $uri) {
        expect(Route::getRoutes()->match(Request::create('/'.$uri))->getName())->not->toBe('portal.municipalidad', "/{$uri} cae en la página de una municipalidad");
    }
});

test('el panel de RRHH de la municipalidad sigue en su ruta', function () {
    $municipalidad = Municipalidad::factory()->create();

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->get(route('rrhh.convocatorias.index', $municipalidad))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('rrhh/convocatorias/index', false));
});

test('un evaluador o un postulante también ven la página', function (Closure $cuenta) {
    $municipalidad = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS VISIBLE']);

    $this->actingAs($cuenta());

    expect(array_column(propsDeLaMunicipalidad($municipalidad)['convocatorias']['data'], 'codigo'))->toBe(['CAS VISIBLE']);
})->with([
    'evaluador' => [fn () => crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create())->conDobleFactor())],
    'postulante' => [fn () => crearPostulante()->user],
]);
