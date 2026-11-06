<?php

use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/**
 * URI de cada ruta GET de `/{municipalidad}/rrhh`, por nombre de ruta, con el slug de la
 * municipalidad propia y cualquier otro parámetro relleno con el ID de un dato global (para
 * que tampoco lo resuelva).
 *
 * @return array<string, string>
 */
function rutasGetDeRrhh(string $slug, int $idAjeno): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $ruta): bool => str_starts_with($ruta->uri(), '{municipalidad}/rrhh') && in_array('GET', $ruta->methods(), true))
        ->mapWithKeys(fn (LaravelRoute $ruta): array => [(string) $ruta->getName() => '/'.preg_replace(
            '/\{[^}]+\}/',
            (string) $idAjeno,
            str_replace('{municipalidad}', $slug, $ruta->uri()),
        )])
        ->all();
}

/*
| Relajación aceptada de forma explícita (T190; FR-023, R-25): el nombre del plan propio solo
| puede aparecer en «Mi plan» (`rrhh.plan.show`); en cualquier otra ruta de RRHH sigue
| prohibido. El plan ajeno se crea oculto para que tampoco aparezca en el catálogo de «Mi plan».
*/
test('ninguna ruta de /{municipalidad}/rrhh muestra municipalidades ajenas, planes ni datos de postulantes', function () {
    $planPropio = Plan::factory()->create(['nombre' => 'PlanReservadoPropio']);
    $planAjeno = Plan::factory()->oculto()->create(['nombre' => 'PlanReservadoAjeno']);
    $propia = Municipalidad::factory()->for($planPropio)->create();
    $ajena = Municipalidad::factory()->for($planAjeno)->create(['razon_social' => 'Municipalidad Distrital Ajena Quispicanchi']);
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());
    $postulante = crearUsuarioGlobal(User::factory()->postulante()->state([
        'name' => 'Postulante Nunca Visible',
        'email' => 'postulante.nunca.visible@correo.pe',
    ]));

    $rutas = rutasGetDeRrhh($propia->slug, $postulante->id);

    expect($rutas)->not->toBe([]);

    foreach ($rutas as $nombre => $uri) {
        $respuesta = $this->actingAs($rrhh)->get($uri);

        expect($respuesta->status())->toBeLessThan(500, "{$uri} respondió {$respuesta->status()}")
            ->and($respuesta->getContent())
            ->not->toContain($ajena->razon_social)
            ->not->toContain($ajena->ruc)
            ->not->toContain($ajena->slug)
            ->not->toContain($planAjeno->nombre)
            ->not->toContain($postulante->name)
            ->not->toContain($postulante->email);

        if ($nombre !== 'rrhh.plan.show') {
            // Con `not->toContain`, un segundo argumento sería otra aguja y la negación pasaría siempre.
            expect(str_contains((string) $respuesta->getContent(), $planPropio->nombre))->toBeFalse("{$uri} muestra el plan propio fuera de Mi plan");
        }
    }
});

test('un plan oculto ajeno no aparece en ninguna ruta de RRHH, incluida rrhh.plan.show', function () {
    $planPropio = Plan::factory()->create();
    $ocultoAjeno = Plan::factory()->oculto()->create(['nombre' => 'PlanOcultoAjenoZ9']);
    $propia = Municipalidad::factory()->for($planPropio)->create();
    Municipalidad::factory()->for($ocultoAjeno)->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());

    foreach (rutasGetDeRrhh($propia->slug, $rrhh->id) as $uri) {
        $respuesta = $this->actingAs($rrhh)->get($uri);

        expect($respuesta->status())->toBeLessThan(500, "{$uri} respondió {$respuesta->status()}")
            ->and($respuesta->getContent())->not->toContain('PlanOcultoAjenoZ9');
    }
});

test('un RRHH recibe 403 en la lista de planes del Súper Admin (rol insuficiente)', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());

    $this->actingAs($rrhh)->get('/admin/planes')->assertForbidden();
});
