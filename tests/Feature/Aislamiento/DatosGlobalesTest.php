<?php

use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/**
 * URI de cada ruta GET de `/{municipalidad}/rrhh`, con el slug de la municipalidad propia y
 * cualquier otro parámetro relleno con el ID de un dato global (para que tampoco lo resuelva).
 *
 * @return list<string>
 */
function rutasGetDeRrhh(string $slug, int $idAjeno): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $ruta): bool => str_starts_with($ruta->uri(), '{municipalidad}/rrhh') && in_array('GET', $ruta->methods(), true))
        ->map(fn (LaravelRoute $ruta): string => '/'.preg_replace(
            '/\{[^}]+\}/',
            (string) $idAjeno,
            str_replace('{municipalidad}', $slug, $ruta->uri()),
        ))
        ->values()
        ->all();
}

test('ninguna ruta de /{municipalidad}/rrhh muestra municipalidades ajenas, planes ni datos de postulantes', function () {
    $planPropio = Plan::factory()->create(['nombre' => 'PlanReservadoPropio']);
    $planAjeno = Plan::factory()->create(['nombre' => 'PlanReservadoAjeno']);
    $propia = Municipalidad::factory()->for($planPropio)->create();
    $ajena = Municipalidad::factory()->for($planAjeno)->create(['razon_social' => 'Municipalidad Distrital Ajena Quispicanchi']);
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());
    $postulante = crearUsuarioGlobal(User::factory()->postulante()->state([
        'name' => 'Postulante Nunca Visible',
        'email' => 'postulante.nunca.visible@correo.pe',
    ]));

    $rutas = rutasGetDeRrhh($propia->slug, $postulante->id);

    expect($rutas)->not->toBe([]);

    foreach ($rutas as $uri) {
        $respuesta = $this->actingAs($rrhh)->get($uri);

        expect($respuesta->status())->toBeLessThan(500, "{$uri} respondió {$respuesta->status()}")
            ->and($respuesta->getContent())
            ->not->toContain($ajena->razon_social)
            ->not->toContain($ajena->ruc)
            ->not->toContain($ajena->slug)
            ->not->toContain($planPropio->nombre)
            ->not->toContain($planAjeno->nombre)
            ->not->toContain($postulante->name)
            ->not->toContain($postulante->email);
    }
});
