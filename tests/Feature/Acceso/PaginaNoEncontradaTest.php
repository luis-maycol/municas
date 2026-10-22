<?php

use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'municipalidad', 'rol:rrhh'])
        ->get('{municipalidad:slug}/rrhh/prueba-404', fn () => 'ok');
});

test('un recurso inexistente y uno de otra municipalidad devuelven el mismo 404', function () {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());

    $inexistente = $this->actingAs($rrhh)->get('/no-existe-esta-municipalidad/rrhh/prueba-404');
    $deOtraMunicipalidad = $this->actingAs($rrhh)->get("/{$ajena->slug}/rrhh/prueba-404");

    $inexistente->assertNotFound()->assertInertia(fn ($pagina) => $pagina->component('errors/no-encontrado'));
    $deOtraMunicipalidad->assertNotFound()->assertInertia(fn ($pagina) => $pagina->component('errors/no-encontrado'));

    $sinUrl = fn (TestResponse $respuesta): array => Arr::except($respuesta->viewData('page'), ['url']);

    expect($sinUrl($deOtraMunicipalidad))->toBe($sinUrl($inexistente));
});

test('una ruta que no existe renderiza la página 404 en español', function () {
    $this->get('/esta-ruta-no-existe')
        ->assertNotFound()
        ->assertInertia(fn ($pagina) => $pagina->component('errors/no-encontrado'));
});

test('una petición JSON conserva la respuesta JSON de 404', function () {
    $this->getJson('/esta-ruta-no-existe')->assertNotFound()->assertJsonStructure(['message']);
});
