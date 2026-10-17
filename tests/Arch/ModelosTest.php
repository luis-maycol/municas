<?php

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

test('todo modelo de app/Models declara su tabla con #[Table]', function () {
    $sinTabla = collect(glob(app_path('Models/*.php')))
        ->map(fn (string $archivo): string => 'App\\Models\\'.basename($archivo, '.php'))
        ->filter(fn (string $clase): bool => is_subclass_of($clase, Model::class))
        ->reject(fn (string $clase): bool => (new ReflectionClass($clase))->getAttributes(Table::class) !== [])
        ->values()
        ->all();

    expect($sinTabla)->toBe([]);
});
