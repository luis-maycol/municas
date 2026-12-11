<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

test('todo primer segmento estático de las rutas con formato de slug está en slugs_reservados', function () {
    $segmentos = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($ruta): string => explode('/', ltrim($ruta->uri(), '/'))[0])
        ->filter(fn (string $segmento): bool => $segmento !== '' && ! Str::startsWith($segmento, '{'))
        ->filter(fn (string $segmento): bool => preg_match('/^[a-z0-9-]{3,40}$/', $segmento) === 1)
        ->unique()
        ->sort()
        ->values();

    $sinReservar = $segmentos->diff(config('municas.slugs_reservados'))->values()->all();

    expect($sinReservar)->toBe([]);
});

test('asistente está reservado aunque no sea una ruta de Laravel: lo ocupa la ruta del Worker en el borde', function () {
    // R-123: `municas.online/asistente/*` va al Worker del asistente antes de llegar a Laravel, así
    // que una municipalidad con ese identificador quedaría tapada.
    expect(config('municas.slugs_reservados'))->toContain('asistente');
});
