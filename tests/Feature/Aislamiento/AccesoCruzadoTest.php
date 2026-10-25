<?php

use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;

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
