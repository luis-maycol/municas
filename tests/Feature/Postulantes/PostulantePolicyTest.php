<?php

use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('solo el dueño ve y actualiza su perfil de postulante', function () {
    $postulante = crearPostulante();
    $otro = crearPostulante();

    expect(Gate::forUser($postulante->user)->allows('view', $postulante))->toBeTrue()
        ->and(Gate::forUser($postulante->user)->allows('update', $postulante))->toBeTrue()
        ->and(Gate::forUser($otro->user)->allows('view', $postulante))->toBeFalse()
        ->and(Gate::forUser($otro->user)->allows('update', $postulante))->toBeFalse();
});

test('ni el personal ni el Súper Admin ven ni actualizan el perfil de un postulante', function (Closure $actor) {
    $postulante = crearPostulante();
    $usuario = $actor();

    expect(Gate::forUser($usuario)->allows('view', $postulante))->toBeFalse()
        ->and(Gate::forUser($usuario)->allows('update', $postulante))->toBeFalse();
})->with([
    'RRHH' => fn (): User => User::factory()->rrhh(Municipalidad::factory()->create())->make(['id' => 999_001]),
    'Súper Admin' => fn (): User => User::factory()->superAdmin()->make(['id' => 999_002]),
]);

test('postular se niega a una cuenta que no es de postulante, aunque tenga el correo verificado', function () {
    $rrhh = User::factory()->rrhh(Municipalidad::factory()->create())->make();

    $respuesta = Gate::forUser($rrhh)->inspect('postular');

    expect($respuesta->allowed())->toBeFalse()
        ->and($respuesta->message())->toContain('postulante');
});
