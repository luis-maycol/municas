<?php

use App\Models\Municipalidad;
use App\Models\User;
use App\Policies\UserPolicy;

dataset('actores_sin_permiso', [
    'evaluador de la misma municipalidad' => fn (Municipalidad $propia, Municipalidad $ajena): User => User::factory()->evaluador($propia)->make(),
    'RRHH de otra municipalidad' => fn (Municipalidad $propia, Municipalidad $ajena): User => User::factory()->rrhh($ajena)->make(),
    'postulante' => fn (Municipalidad $propia, Municipalidad $ajena): User => User::factory()->postulante()->make(),
    'Súper Admin' => fn (Municipalidad $propia, Municipalidad $ajena): User => User::factory()->superAdmin()->make(),
]);

test('el RRHH de la municipalidad lista y ve a su personal', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = User::factory()->rrhh($propia)->make();
    $evaluador = User::factory()->evaluador($propia)->make();

    expect((new UserPolicy)->viewAny($rrhh, $propia))->toBeTrue()
        ->and((new UserPolicy)->view($rrhh, $evaluador))->toBeTrue();
});

test('nadie más lista ni ve al personal de la municipalidad', function (Closure $actor) {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $usuario = $actor($propia, $ajena);
    $evaluador = User::factory()->evaluador($propia)->make();

    expect((new UserPolicy)->viewAny($usuario, $propia))->toBeFalse()
        ->and((new UserPolicy)->view($usuario, $evaluador))->toBeFalse();
})->with('actores_sin_permiso');

test('el RRHH no ve cuentas globales sin municipalidad', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = User::factory()->rrhh($propia)->make();

    expect((new UserPolicy)->view($rrhh, User::factory()->postulante()->make()))->toBeFalse();
});

test('el RRHH de la municipalidad crea, cambia el rol, desactiva y reactiva a su personal', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = User::factory()->rrhh($propia)->make(['id' => 1]);
    $evaluador = User::factory()->evaluador($propia)->make(['id' => 2]);
    $politica = new UserPolicy;

    expect($politica->create($rrhh, $propia))->toBeTrue()
        ->and($politica->update($rrhh, $evaluador))->toBeTrue()
        ->and($politica->desactivar($rrhh, $evaluador))->toBeTrue()
        ->and($politica->reactivar($rrhh, $evaluador))->toBeTrue();
});

test('nadie más crea ni administra al personal de la municipalidad', function (Closure $actor) {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $usuario = $actor($propia, $ajena);
    $evaluador = User::factory()->evaluador($propia)->make();
    $politica = new UserPolicy;

    expect($politica->create($usuario, $propia))->toBeFalse()
        ->and($politica->update($usuario, $evaluador))->toBeFalse()
        ->and($politica->desactivar($usuario, $evaluador))->toBeFalse()
        ->and($politica->reactivar($usuario, $evaluador))->toBeFalse();
})->with('actores_sin_permiso');

test('el RRHH no se desactiva a sí mismo, pero sí puede cambiar su rol', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = User::factory()->rrhh($propia)->make(['id' => 1]);

    expect((new UserPolicy)->desactivar($rrhh, $rrhh))->toBeFalse()
        ->and((new UserPolicy)->update($rrhh, $rrhh))->toBeTrue();
});

test('el RRHH no administra cuentas globales sin municipalidad', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = User::factory()->rrhh($propia)->make(['id' => 1]);
    $postulante = User::factory()->postulante()->make(['id' => 2]);

    expect((new UserPolicy)->update($rrhh, $postulante))->toBeFalse()
        ->and((new UserPolicy)->desactivar($rrhh, $postulante))->toBeFalse()
        ->and((new UserPolicy)->reactivar($rrhh, $postulante))->toBeFalse();
});

test('el RRHH restablece el doble factor de evaluadores y otros RRHH de su municipalidad, nunca el suyo', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = User::factory()->rrhh($propia)->make(['id' => 1]);
    $politica = new UserPolicy;

    expect($politica->restablecerDobleFactor($rrhh, User::factory()->evaluador($propia)->make(['id' => 2])))->toBeTrue()
        ->and($politica->restablecerDobleFactor($rrhh, User::factory()->rrhh($propia)->make(['id' => 3])))->toBeTrue()
        ->and($politica->restablecerDobleFactor($rrhh, $rrhh))->toBeFalse()
        ->and($politica->restablecerDobleFactor($rrhh, User::factory()->evaluador(Municipalidad::factory()->create())->make(['id' => 4])))->toBeFalse()
        ->and($politica->restablecerDobleFactor($rrhh, User::factory()->superAdmin()->make(['id' => 5])))->toBeFalse()
        ->and($politica->restablecerDobleFactor($rrhh, User::factory()->postulante()->make(['id' => 6])))->toBeFalse();
});

test('el Súper Admin restablece el doble factor de RRHH y de otros Súper Admin, nunca el suyo', function () {
    $propia = Municipalidad::factory()->create();
    $superAdmin = User::factory()->superAdmin()->make(['id' => 1]);
    $politica = new UserPolicy;

    expect($politica->restablecerDobleFactor($superAdmin, User::factory()->rrhh($propia)->make(['id' => 2])))->toBeTrue()
        ->and($politica->restablecerDobleFactor($superAdmin, User::factory()->superAdmin()->make(['id' => 3])))->toBeTrue()
        ->and($politica->restablecerDobleFactor($superAdmin, $superAdmin))->toBeFalse()
        ->and($politica->restablecerDobleFactor($superAdmin, User::factory()->evaluador($propia)->make(['id' => 4])))->toBeFalse()
        ->and($politica->restablecerDobleFactor($superAdmin, User::factory()->postulante()->make(['id' => 5])))->toBeFalse();
});

test('el evaluador y el postulante no restablecen el doble factor de nadie', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = User::factory()->rrhh($propia)->make(['id' => 3]);

    expect((new UserPolicy)->restablecerDobleFactor(User::factory()->evaluador($propia)->make(['id' => 1]), $rrhh))->toBeFalse()
        ->and((new UserPolicy)->restablecerDobleFactor(User::factory()->postulante()->make(['id' => 2]), $rrhh))->toBeFalse();
});
