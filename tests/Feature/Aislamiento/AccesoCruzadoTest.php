<?php

use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Models\Sustento;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pest\Repositories\DatasetsRepository;

/**
 * La página de 404 sin `url`, que siempre refleja la ruta pedida: el resto del cuerpo debe
 * ser idéntico para un recurso inexistente y uno ajeno (FR-015, SC-002).
 *
 * @return array<string, mixed>
 */
function paginaDeNoEncontrado(TestResponse $respuesta): array
{
    $respuesta->assertNotFound()->assertInertia(fn ($pagina) => $pagina->component('errors/no-encontrado'));

    return Arr::except($respuesta->viewData('page'), ['url']);
}

/**
 * @return list<string>
 */
function correosDelListado(TestResponse $respuesta): array
{
    return collect($respuesta->assertOk()->viewData('page')['props']['usuarios']['data'])
        ->pluck('email')
        ->sort()
        ->values()
        ->all();
}

test('RRHH ve el listado de su municipalidad y el de otra da el mismo 404 que un slug inexistente', function () {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());

    $this->actingAs($rrhh)->get("/{$propia->slug}/rrhh/usuarios")->assertOk();

    $deOtraMunicipalidad = $this->actingAs($rrhh)->get("/{$ajena->slug}/rrhh/usuarios");
    $inexistente = $this->actingAs($rrhh)->get('/no-existe-esta-municipalidad/rrhh/usuarios');

    expect(paginaDeNoEncontrado($deOtraMunicipalidad))->toBe(paginaDeNoEncontrado($inexistente));
});

test('el listado de RRHH solo contiene al personal de su municipalidad, sin usuarios de otra ni postulantes', function () {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor()->state(['email' => 'rrhh@propia.pe']));
    crearUsuarioGlobal(User::factory()->evaluador($propia)->state(['email' => 'evaluador@propia.pe']));
    crearUsuarioGlobal(User::factory()->rrhh($ajena)->state(['email' => 'rrhh@ajena.pe']));
    crearUsuarioGlobal(User::factory()->postulante()->state(['email' => 'postulante@correo.pe']));
    crearUsuarioGlobal(User::factory()->superAdmin()->state(['email' => 'admin@municas.pe']));

    $respuesta = $this->actingAs($rrhh)->get("/{$propia->slug}/rrhh/usuarios");

    expect(correosDelListado($respuesta))->toBe(['evaluador@propia.pe', 'rrhh@propia.pe']);
});

test('un tenant_id enviado en la petición se ignora y el listado sigue siendo el de la municipalidad de la ruta', function () {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor()->state(['email' => 'rrhh@propia.pe']));
    crearUsuarioGlobal(User::factory()->rrhh($ajena)->state(['email' => 'rrhh@ajena.pe']));

    $respuesta = $this->actingAs($rrhh)->get("/{$propia->slug}/rrhh/usuarios?tenant_id={$ajena->id}");

    expect(correosDelListado($respuesta))->toBe(['rrhh@propia.pe']);
});

/**
 * Relee la cuenta como al terminar la petición: la municipalidad actual (servicio `scoped`)
 * sigue fijada en la prueba con la de la última petición.
 */
function cuentaTrasLaPeticion(User $usuario): User
{
    app(MunicipalidadActual::class)->limpiar();

    return app(MunicipalidadActual::class)->sinAislamiento(fn (): User => User::query()->findOrFail($usuario->id));
}

test('PATCH /{a}/rrhh/usuarios/{usuario de B} responde el mismo 404 que un ID inexistente, nunca 500', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create()));

    $deOtraMunicipalidad = $this->actingAs($rrhh)->patch("/{$propia->slug}/rrhh/usuarios/{$ajeno->id}", ['rol' => 'rrhh']);
    $inexistente = $this->actingAs($rrhh)->patch("/{$propia->slug}/rrhh/usuarios/999999", ['rol' => 'rrhh']);

    expect(paginaDeNoEncontrado($deOtraMunicipalidad))->toBe(paginaDeNoEncontrado($inexistente))
        ->and(cuentaTrasLaPeticion($ajeno)->rol)->toBe(Rol::Evaluador);
});

test('POST /{a}/rrhh/usuarios/{usuario de B}/desactivar responde el mismo 404 que un ID inexistente, nunca 500', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create()));

    $deOtraMunicipalidad = $this->actingAs($rrhh)->post("/{$propia->slug}/rrhh/usuarios/{$ajeno->id}/desactivar");
    $inexistente = $this->actingAs($rrhh)->post("/{$propia->slug}/rrhh/usuarios/999999/desactivar");

    expect(paginaDeNoEncontrado($deOtraMunicipalidad))->toBe(paginaDeNoEncontrado($inexistente))
        ->and(cuentaTrasLaPeticion($ajeno)->desactivado_en)->toBeNull();
});

test('POST /{a}/rrhh/usuarios/{usuario de B}/restablecer-doble-factor responde el mismo 404 que un ID inexistente, nunca 500', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());
    $ajeno = crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor());

    $deOtraMunicipalidad = $this->actingAs($rrhh)->post("/{$propia->slug}/rrhh/usuarios/{$ajeno->id}/restablecer-doble-factor");
    $inexistente = $this->actingAs($rrhh)->post("/{$propia->slug}/rrhh/usuarios/999999/restablecer-doble-factor");

    expect(paginaDeNoEncontrado($deOtraMunicipalidad))->toBe(paginaDeNoEncontrado($inexistente))
        ->and(cuentaTrasLaPeticion($ajeno)->two_factor_confirmed_at)->not->toBeNull();
});

test('el Súper Admin resuelve /admin/usuarios/{user} de cualquier municipalidad sin excepción', function () {
    $superAdmin = superAdminConDobleFactor();
    $rrhhDeA = crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor());
    $rrhhDeB = crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor());

    foreach ([$rrhhDeA, $rrhhDeB] as $rrhh) {
        $this->actingAs($superAdmin)
            ->post("/admin/usuarios/{$rrhh->id}/restablecer-doble-factor")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        expect(cuentaTrasLaPeticion($rrhh)->two_factor_confirmed_at)->toBeNull();
    }
});

/*
|--------------------------------------------------------------------------
| Postulación y selección (feature 005): acceso cruzado (FR-034, SC-005, T439)
|--------------------------------------------------------------------------
*/

/**
 * Postulación enviada de un postulante en la municipalidad propia, con los parámetros de sus
 * rutas, y otra municipalidad.
 *
 * @return array{propia: Municipalidad, ajena: Municipalidad, convocatoria: Convocatoria, puesto: Puesto, postulante: Postulante, postulacion: Postulacion, sustento: int, requisito: int}
 */
function escenarioDeCruce(): array
{
    Storage::fake('archivos');
    $propia = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($propia);
    $puesto = puestoDe($convocatoria);
    $postulante = crearPostulante();
    $borrador = borradorCompletoDe($postulante, $puesto);
    enviarPostulacion($postulante, $convocatoria, 1)->assertSessionHasNoErrors();

    return [
        'propia' => $propia,
        'ajena' => Municipalidad::factory()->create(),
        'convocatoria' => $convocatoria,
        'puesto' => $puesto,
        'postulante' => $postulante,
        'postulacion' => postulacionDe($postulante, $convocatoria),
        'sustento' => consultarSinAislamiento(fn (): int => Sustento::query()->where('postulacion_id', $borrador->id)->value('id')),
        'requisito' => consultarSinAislamiento(fn (): int => $puesto->requisitos()->value('id')),
    ];
}

/**
 * Pide la ruta `postulacion.{nombre}` de la convocatoria propia bajo el identificador `$slug`,
 * con los IDs del escenario y un cuerpo válido.
 *
 * @param  array<string, mixed>  $escenario
 */
function peticionDeCruce(array $escenario, string $nombre, User $usuario, string $slug): TestResponse
{
    $sustento = ['sustento' => $escenario['sustento']];
    $revision = ['revision' => 1];

    [$metodo, $parametros, $cuerpo] = match ($nombre) {
        'show' => ['get', [], []],
        'store' => ['post', [], ['puesto_id' => $escenario['puesto']->id]],
        'puesto.update' => ['patch', [], [...$revision, 'puesto_id' => $escenario['puesto']->id]],
        'requisitos.update' => ['patch', ['requisito' => $escenario['requisito']], [...$revision, 'declaracion' => 'Cumplo.']],
        'bonificaciones.update' => ['patch', [], $revision],
        'declaraciones.update' => ['patch', [], $revision],
        'sustentos.store' => ['post', [], ['requisito_id' => $escenario['requisito'], 'nombre' => 'titulo.pdf', 'tamano_bytes' => 1024, 'sha256' => str_repeat('a', 64)]],
        'sustentos.confirmar' => ['post', $sustento, []],
        'sustentos.show' => ['get', $sustento, []],
        'sustentos.destroy' => ['delete', $sustento, []],
        'envios.store' => ['post', [], [...$revision, 'aceptaciones' => [], 'consentimiento' => true]],
        'retiro.store' => ['post', [], ['confirmacion' => true]],
        'constancias.show' => ['get', ['numero' => 1], []],
    };

    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->{$metodo}(route("postulacion.{$nombre}", [$slug, $escenario['convocatoria']->id, ...$parametros]), $cuerpo);
}

/**
 * Lo que un acceso cruzado no puede cambiar.
 *
 * @return array<string, mixed>
 */
function huellaDeCruce(Postulacion $postulacion): array
{
    return consultarSinAislamiento(fn (): array => [
        'postulacion' => Postulacion::query()->findOrFail($postulacion->id)->only(['estado', 'revision', 'puesto_id', 'borrador', 'ultima_version']),
        'sustentos' => Sustento::query()->where('postulacion_id', $postulacion->id)->orderBy('id')->get(['id', 'estado', 'desvinculado_en'])->toArray(),
    ]);
}

/**
 * Rutas de evaluación, resultados y reclamos (feature 006) que cubren otras pruebas de aislamiento.
 *
 * @return list<string>
 */
function rutasDeLaEvaluacion(): array
{
    return [
        'postulacion.resultados.show', 'postulacion.reclamos.store',
        'seleccion.evaluacion.index', 'seleccion.curricular.index', 'seleccion.curricular.show', 'seleccion.curricular.update',
        'seleccion.entrevista.index', 'seleccion.entrevista.update', 'seleccion.finales.index', 'seleccion.desempates.update',
        'seleccion.actas.store', 'seleccion.actas.show', 'seleccion.actas.escaneo.store', 'seleccion.actas.escaneo.confirmar', 'seleccion.actas.escaneo.show',
        'seleccion.publicaciones.store', 'seleccion.conclusion.store', 'seleccion.desierta.store',
        'seleccion.reclamos.index', 'seleccion.reclamos.update',
    ];
}

dataset('rutas_de_postulacion', [
    'show', 'store', 'puesto.update', 'requisitos.update', 'bonificaciones.update', 'declaraciones.update',
    'sustentos.store', 'sustentos.confirmar', 'sustentos.show', 'sustentos.destroy', 'envios.store',
    'retiro.store', 'constancias.show',
]);

test('las pruebas de acceso cruzado cubren todas las rutas de la postulación y de selección', function () {
    $registradas = collect(Route::getRoutes()->getRoutes())
        ->map(fn (LaravelRoute $ruta): string => (string) $ruta->getName())
        ->filter(fn (string $nombre): bool => Str::is(['postulacion.*', 'seleccion.*', 'postulante.postulaciones.*', 'portal.constancias.*'], $nombre))
        ->sort()->values()->all();
    $cubiertas = collect(DatasetsRepository::resolve(['rutas_de_postulacion'], __FILE__))
        ->map(fn (array $valores): string => "postulacion.{$valores[0]}")
        ->push('seleccion.index', 'seleccion.postulaciones.index', 'seleccion.postulaciones.exportar', 'seleccion.postulaciones.show', 'seleccion.sustentos.show', 'postulante.postulaciones.index', 'portal.constancias.show')
        // Feature 006 (T559): su acceso cruzado se prueba en tests/Feature/Evaluacion y tests/Feature/Reclamos/AislamientoDeReclamosTest.php.
        ->push(...rutasDeLaEvaluacion())
        ->sort()->values()->all();

    expect($cubiertas)->toBe($registradas);
});

test('una ruta de la postulación pedida bajo otra municipalidad responde 404 y no cambia nada', function (string $nombre) {
    $escenario = escenarioDeCruce();
    $usuario = $escenario['postulante']->user;
    $antes = huellaDeCruce($escenario['postulacion']);

    peticionDeCruce($escenario, $nombre, $usuario, $escenario['ajena']->slug)->assertNotFound();

    expect(huellaDeCruce($escenario['postulacion']))->toEqual($antes)
        // Control: bajo su municipalidad la misma dirección existe para el dueño.
        ->and(peticionDeCruce($escenario, $nombre, $usuario, $escenario['propia']->slug)->getStatusCode())->not->toBe(404);
})->with('rutas_de_postulacion');

// `show` y `store` no se listan: sin postulación propia muestran el inicio o crean la suya.
test('otro postulante sin postulación en la convocatoria recibe 404 y no cambia la ajena', function (string $nombre) {
    $escenario = escenarioDeCruce();
    $antes = huellaDeCruce($escenario['postulacion']);

    peticionDeCruce($escenario, $nombre, crearPostulante()->user, $escenario['propia']->slug)->assertNotFound();

    expect(huellaDeCruce($escenario['postulacion']))->toEqual($antes);
})->with([
    'puesto.update', 'requisitos.update', 'bonificaciones.update', 'declaraciones.update', 'sustentos.store',
    'sustentos.confirmar', 'sustentos.show', 'sustentos.destroy', 'envios.store', 'retiro.store', 'constancias.show',
]);

test('otro postulante con su propio borrador no alcanza los sustentos ni la constancia ajenos', function (string $nombre) {
    $escenario = escenarioDeCruce();
    $otro = crearPostulante();
    borradorCompletoDe($otro, $escenario['puesto']);
    $antes = huellaDeCruce($escenario['postulacion']);

    peticionDeCruce($escenario, $nombre, $otro->user, $escenario['propia']->slug)->assertNotFound();

    expect(huellaDeCruce($escenario['postulacion']))->toEqual($antes);
})->with(['sustentos.confirmar', 'sustentos.show', 'sustentos.destroy', 'constancias.show']);

test('«Mis postulaciones» de otro postulante no muestra la ajena', function () {
    $escenario = escenarioDeCruce();
    $codigo = $escenario['postulacion']->codigoVisible();
    $listado = function (User $usuario): string {
        app(MunicipalidadActual::class)->limpiar();

        return (string) json_encode(propsDeInertia($this->actingAs($usuario)->get(route('postulante.postulaciones.index'))));
    };

    expect($listado->call($this, $escenario['postulante']->user))->toContain($codigo)
        ->and($listado->call($this, crearPostulante()->user))->not->toContain($codigo);
});

test('la verificación de una constancia bajo otra municipalidad responde 404', function () {
    $escenario = escenarioDeCruce();
    $codigo = $escenario['postulacion']->codigo;
    $verificar = function (string $slug) use ($codigo): TestResponse {
        app(MunicipalidadActual::class)->limpiar();

        return test()->get(route('portal.constancias.show', [$slug, $codigo]));
    };

    $verificar($escenario['propia']->slug)->assertOk();
    $verificar($escenario['ajena']->slug)->assertNotFound();
});

test('RRHH de otra municipalidad recibe 404 en las rutas de selección, con cualquiera de los dos identificadores', function (string $nombre) {
    $escenario = escenarioDeCruce();
    ['propia' => $propia, 'ajena' => $ajena, 'convocatoria' => $convocatoria] = $escenario;
    // Tras el cierre, para que el dueño sí pueda abrir la lista y los expedientes.
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));
    $ids = [$convocatoria->id, $escenario['postulacion']->id, $escenario['sustento']];
    $parametros = match ($nombre) {
        'index' => [],
        'postulaciones.index', 'postulaciones.exportar' => array_slice($ids, 0, 1),
        'postulaciones.show' => array_slice($ids, 0, 2),
        'sustentos.show' => $ids,
    };
    $pedir = function (User $usuario, string $slug) use ($nombre, $parametros): TestResponse {
        app(MunicipalidadActual::class)->limpiar();

        return test()->actingAs($usuario)->get(route("seleccion.{$nombre}", [$slug, ...$parametros]));
    };
    $ajeno = rrhhDeConvocatorias($ajena);

    $pedir($ajeno, $propia->slug)->assertNotFound();

    // En la suya la convocatoria ajena no existe; `index` no nombra ninguna.
    if ($nombre !== 'index') {
        $pedir($ajeno, $ajena->slug)->assertNotFound();
    }

    expect($pedir(rrhhDeConvocatorias($propia), $propia->slug)->getStatusCode())->not->toBe(404);
})->with(['index', 'postulaciones.index', 'postulaciones.exportar', 'postulaciones.show', 'sustentos.show']);
