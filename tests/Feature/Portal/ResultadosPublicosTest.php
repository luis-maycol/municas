<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Puesto;
use App\Models\ResultadoPublicado;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

// Página pública de resultados (FR-025, FR-026, FR-028, SC-006, SC-008, R-107): sin sesión,
// del Primary, sin caché y sin indexar.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Carmen Alto']);
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
});

/**
 * Publica la curricular con dos postulaciones: una apta y una no apta.
 */
function publicarConDosPostulaciones(): Publicacion
{
    [$acta] = convocatoriaConActa(test()->convocatoria, test()->rrhh);

    return publicarCurricular(test()->convocatoria, test()->rrhh, $acta);
}

function urlDeResultados(?Convocatoria $convocatoria = null, ?string $slug = null, array $consulta = []): string
{
    $convocatoria ??= test()->convocatoria;

    return route('portal.resultados.show', [$slug ?? test()->municipalidad->slug, $convocatoria->id, ...$consulta]);
}

function verResultados(?string $url = null): TestResponse
{
    $url ??= urlDeResultados();
    auth()->logout();
    app(MunicipalidadActual::class)->limpiar();

    return test()->get($url);
}

test('sin sesión la página muestra apellidos y nombres, el DNI parcial y «Apto» o «No apto» por puesto', function () {
    publicarConDosPostulaciones();

    verResultados()->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->component('portal/resultados', false)
        ->where('municipalidad.razon_social', 'Municipalidad Distrital de Carmen Alto')
        ->where('convocatoria.codigo', $this->convocatoria->codigo)
        ->where('etapa_actual', 'curricular')
        ->has('etapas', 1)
        ->where('etapas.0.etiqueta', 'Evaluación curricular')
        ->where('etapas.0.actualizada_en', null)
        ->has('puestos', 1)
        ->where('puestos.0.cargo', 'Puesto 1')
        ->where('puestos.0.total', 2)
        ->where('resultados.total', 2)
        ->where('resultados.data', fn ($filas): bool => collect($filas)->pluck('resultado_etiqueta')->sort()->values()->all() === ['Apto', 'No apto']
            && collect($filas)->pluck('nombres')->sort()->values()->all() === ['Postulante 1', 'Postulante 2']
            && collect($filas)->every(fn (array $fila): bool => preg_match('/^\*{4}\d{4}$/', $fila['dni_parcial']) === 1)));
});

test('la fecha de publicación va en UTC para mostrarse en Lima y «actualizada» solo aparece desde la publicación 2', function () {
    $primera = publicarConDosPostulaciones();

    $props = propsDeInertia(verResultados());
    expect($props['etapas'][0]['publicada_en'])->toBe($primera->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'))
        ->and($props['etapas'][0]['plazo_reclamos']['fin'])->toBe($primera->reclamos_fin_en->utc()->format('Y-m-d\TH:i:s.u\Z'));

    $segundaActa = enContextoGlobal(fn () => Acta::factory()->de($this->convocatoria)->create(['numero' => 2]));
    $segunda = enContextoGlobal(fn (): Publicacion => Publicacion::factory()->de($this->convocatoria)->create([
        'numero' => 2,
        'acta_id' => $segundaActa->id,
        'publicada_en' => horaDeLaBd()->addMinute(),
    ]));
    enContextoGlobal(fn () => ResultadoPublicado::factory()->de($segunda, Postulacion::query()->firstOrFail())->create(['puesto_id' => $this->puesto->id, 'nombres' => 'Nombre corregido']));

    $props = propsDeInertia(verResultados());
    expect($props['etapas'][0]['numero'])->toBe(2)
        ->and($props['etapas'][0]['publicada_en'])->toBe($primera->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'))
        ->and($props['etapas'][0]['actualizada_en'])->toBe($segunda->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'))
        ->and($props['resultados']['data'][0]['nombres'])->toBe('Nombre corregido');
});

test('las props no traen observaciones, declaraciones, sustentos ni la bonificación no aceptada, y el DNI nunca viene completo', function () {
    $puesto = $this->puesto;
    $postulacion = postulacionEnviadaEn($puesto, ['dni' => '45678912', 'nombres' => 'Rosa Huamán Quispe']);
    declararBonificacion($postulacion, 'discapacidad');
    evaluarPostulacionComo($postulacion, 'noApta');
    enContextoGlobal(fn () => Evaluacion::query()->where('postulacion_id', $postulacion->id)->update(['discapacidad_aceptada' => false, 'discapacidad_observacion' => 'Sin certificado vigente.']));
    [$acta] = convocatoriaConActa($this->convocatoria, $this->rrhh, 1);
    publicarCurricular($this->convocatoria, $this->rrhh, $acta);

    $respuesta = verResultados()->assertOk();
    $json = json_encode(propsDeInertia($respuesta));

    expect($json)->toContain('Rosa Huam')
        ->and($json)->toContain('****8912')
        ->and($json)->not->toContain('45678912')
        ->and($json)->not->toContain('No acredita el requisito.')
        ->and($json)->not->toContain('Sin certificado vigente.')
        ->and($json)->not->toContain('discapacidad')
        ->and($json)->not->toContain('observacion')
        ->and($json)->not->toContain('detalle')
        ->and($json)->not->toContain('sustento');
});

test('la respuesta lleva X-Robots-Tag, Cache-Control sin caché y la meta etiqueta robots; no hay mapa del sitio', function () {
    publicarConDosPostulaciones();

    $respuesta = verResultados()->assertOk();

    expect($respuesta->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and((string) $respuesta->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $respuesta->headers->get('Cache-Control'))->toContain('private')
        ->and($respuesta->getContent())->toContain('<meta name="robots" content="noindex, nofollow"')
        ->and(file_exists(public_path('sitemap.xml')))->toBeFalse()
        ->and(Route::has('sitemap'))->toBeFalse()
        ->and(file_get_contents(public_path('robots.txt')))->not->toContain('resultados');
});

test('sin publicaciones o con la convocatoria en borrador responde 404, igual que el slug de otra municipalidad', function () {
    verResultados()->assertNotFound();

    publicarConDosPostulaciones();
    $otra = Municipalidad::factory()->create();

    verResultados(urlDeResultados(slug: $otra->slug))->assertNotFound();
    verResultados(urlDeResultados(slug: 'no-existe-nada'))->assertNotFound();

    enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->convocatoria->id)->update(['estado' => 'borrador']));
    verResultados()->assertNotFound();
});

test('pagina de a 50 por puesto con ?puesto= y ?page=, y la siguiente carga refleja una publicación nueva', function () {
    $publicacion = publicarConDosPostulaciones();
    $segundoPuesto = enContextoGlobal(fn () => Puesto::factory()->de($this->convocatoria)->create(['cargo' => 'Chofer', 'orden' => 5]));
    $fila = ResultadoPublicado::query()->withoutGlobalScopes()->where('publicacion_id', $publicacion->id)->firstOrFail();

    $filas = [];

    for ($numero = 1; $numero <= 120; $numero++) {
        $filas[] = [
            'tenant_id' => $this->municipalidad->id, 'publicacion_id' => $publicacion->id, 'postulacion_id' => $fila->postulacion_id + 1000 + $numero,
            'puesto_id' => $segundoPuesto->id, 'posicion' => $numero, 'codigo' => sprintf('Z%09d', $numero), 'nombres' => "Chofer {$numero}",
            'dni_parcial' => '****0000', 'resultado' => 'apta', 'publico' => '{}', 'puede_reclamar' => 1, 'created_at' => horaDeLaBd()->format('Y-m-d H:i:s.u'),
        ];
    }

    Schema::disableForeignKeyConstraints();
    enContextoGlobal(fn () => ResultadoPublicado::query()->insert($filas));
    Schema::enableForeignKeyConstraints();

    $segunda = propsDeInertia(verResultados(urlDeResultados(consulta: ['puesto' => $segundoPuesto->id, 'page' => 2])));
    $ultima = propsDeInertia(verResultados(urlDeResultados(consulta: ['puesto' => $segundoPuesto->id, 'page' => 3])));

    expect($segunda['puesto_actual'])->toBe($segundoPuesto->id)
        ->and($segunda['resultados'])->toMatchArray(['pagina' => 2, 'ultima_pagina' => 3, 'total' => 120, 'por_pagina' => 50])
        ->and($segunda['resultados']['data'])->toHaveCount(50)
        ->and($segunda['resultados']['data'][0]['nombres'])->toBe('Chofer 51')
        ->and($ultima['resultados']['data'])->toHaveCount(20)
        ->and(collect($segunda['puestos'])->pluck('total', 'cargo')->all())->toBe(['Puesto 1' => 2, 'Chofer' => 120]);
});

test('la ruta lleva el límite de resultados, sin indexar, sin caché y del Primary', function () {
    $ruta = collect(Route::getRoutes()->getRoutesByName())->get('portal.resultados.show');

    expect($ruta->gatherMiddleware())->toContain('throttle:resultados', 'sin.indexar', 'sin.cache', 'leer.primary', 'municipalidad');
});

test('con el límite por defecto, la petición 61 en un minuto responde 429', function () {
    publicarConDosPostulaciones();
    $this->freezeTime();

    for ($peticion = 1; $peticion <= 60; $peticion++) {
        verResultados()->assertOk();
    }

    verResultados()->assertTooManyRequests();
});

test('con el límite configurado en 1000, la petición 61 en un minuto responde 200', function () {
    config()->set('municas.limite_resultados_por_minuto', 1000);
    publicarConDosPostulaciones();
    $this->freezeTime();

    for ($peticion = 1; $peticion <= 61; $peticion++) {
        verResultados()->assertOk();
    }
});

test('sin ?etapa abre en la última etapa publicada; con ?etapa, en la pedida; y los finales traen los pesos de cada etapa', function () {
    publicarConDosPostulaciones();

    $soloCurricular = propsDeInertia(verResultados());

    expect($soloCurricular['etapa_actual'])->toBe('curricular')
        ->and($soloCurricular['pesos'])->toBeNull();

    $acta = enContextoGlobal(fn (): Acta => Acta::factory()->de($this->convocatoria)->create(['etapa' => 'finales', 'numero' => 1]));
    $finales = enContextoGlobal(fn (): Publicacion => Publicacion::factory()->de($this->convocatoria)->create(['etapa' => 'finales', 'numero' => 1, 'acta_id' => $acta->id]));
    $postulacion = consultarSinAislamiento(fn (): Postulacion => Postulacion::query()->where('convocatoria_id', $this->convocatoria->id)->firstOrFail());
    enContextoGlobal(fn () => ResultadoPublicado::factory()->de($finales, $postulacion)->create([
        'puesto_id' => $this->puesto->id,
        'resultado' => 'ganador',
        'orden_merito' => 1,
        'publico' => ['curricular' => 10000, 'entrevista' => 4500, 'total' => 9400, 'bonificaciones' => (object) [], 'final' => 9400],
    ]));

    $ultima = propsDeInertia(verResultados());
    $pedida = propsDeInertia(verResultados(urlDeResultados(consulta: ['etapa' => 'curricular'])));

    expect($ultima['etapa_actual'])->toBe('finales')
        ->and($ultima['pesos'])->toBe(['curricular' => 40, 'entrevista' => 60])
        ->and($ultima['resultados']['data'][0]['publico']['curricular'])->toBe(10000)
        ->and($pedida['etapa_actual'])->toBe('curricular')
        ->and($pedida['pesos'])->toBeNull();
});
