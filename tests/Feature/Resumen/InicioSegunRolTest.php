<?php

use App\Http\Middleware\InicioSegunRol;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// Rojo esperado hasta T208: el middleware PostulanteAlPerfil se renombra a InicioSegunRol y
// lleva al Súper Admin a admin.inicio (que nace en T207).

test('el /dashboard del Súper Admin lo lleva al resumen de la plataforma', function () {
    $this->actingAs(superAdminConDobleFactor())
        ->get(route('dashboard'))
        ->assertRedirect(route('admin.inicio'));
});

test('el /dashboard del postulante sigue llevándolo a su perfil, verificado o no', function () {
    $sinVerificar = crearPostulante(User::factory()->unverified())->user;
    $verificado = crearPostulante()->user;

    $this->actingAs($sinVerificar)->get(route('dashboard'))->assertRedirect(route('postulante.perfil.show'));
    $this->actingAs($verificado)->get(route('dashboard'))->assertRedirect(route('postulante.perfil.show'));
});

test('RRHH y evaluador siguen viendo su inicio en /dashboard', function (string $tipoDeCuenta) {
    $municipalidad = Municipalidad::factory()->create();
    $usuario = crearUsuarioGlobal(match ($tipoDeCuenta) {
        'rrhh' => User::factory()->rrhh($municipalidad)->conDobleFactor(),
        'evaluador' => User::factory()->evaluador($municipalidad)->conDobleFactor(),
    });

    $this->actingAs($usuario)->get(route('dashboard'))->assertOk();
})->with(['rrhh', 'evaluador']);

test('/dashboard usa InicioSegunRol antes de exigir el correo verificado y PostulanteAlPerfil ya no existe', function () {
    $middleware = Route::getRoutes()->getByName('dashboard')->gatherMiddleware();

    expect(class_exists(InicioSegunRol::class))->toBeTrue()
        ->and(class_exists('App\\Http\\Middleware\\PostulanteAlPerfil'))->toBeFalse()
        ->and(app_path('Http/Middleware/PostulanteAlPerfil.php'))->not->toBeFile()
        ->and($middleware)->toContain(InicioSegunRol::class)
        ->and(array_search(InicioSegunRol::class, $middleware, true))->toBeLessThan(array_search('verified', $middleware, true));
});
