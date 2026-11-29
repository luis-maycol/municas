<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

test('las pruebas usan la base municas_test y nunca la de desarrollo', function () {
    expect(config('database.connections.mysql.database'))->toBe('municas_test')
        ->and(DB::connection()->getDatabaseName())->toBe('municas_test');
});

test('.env.testing.example apunta a municas_test y no trae clave; .env.testing no se versiona', function () {
    $ejemplo = File::get(base_path('.env.testing.example'));

    expect($ejemplo)->toContain("APP_ENV=testing\n")
        ->and($ejemplo)->toContain("DB_DATABASE=municas_test\n")
        ->and($ejemplo)->toMatch('/^APP_KEY=$/m')
        ->and(File::get(base_path('.gitignore')))->toMatch('/^\.env\.testing$/m');
});

test('composer no corta los comandos largos y setup crea el .env.testing', function () {
    $composer = json_decode(File::get(base_path('composer.json')), true);

    expect($composer['config']['process-timeout'])->toBe(0)
        ->and($composer['scripts']['setup'])->toContain('@php artisan key:generate --env=testing');
});
