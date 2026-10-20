<?php

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

it('rechaza contraseñas de 11 caracteres', function () {
    $validador = Validator::make(['password' => str_repeat('a', 11)], ['password' => Password::default()]);

    expect($validador->fails())->toBeTrue();
});

it('acepta contraseñas de 12 caracteres sin exigir mayúsculas, números ni símbolos', function () {
    $validador = Validator::make(['password' => str_repeat('a', 12)], ['password' => Password::default()]);

    expect($validador->passes())->toBeTrue();
});
