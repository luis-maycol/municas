<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

// Rojo esperado hasta T339: la landing muestra «Ver convocatorias abiertas» hacia el portal
// (FR-036; supuesto de la 002 que la 004 cumple).

test('la ruta del portal existe y la landing la enlaza con «Ver convocatorias abiertas»', function () {
    $archivos = [resource_path('js/pages/landing.tsx'), ...File::glob(resource_path('js/components/landing/*.tsx'))];

    $conEnlace = collect($archivos)
        ->reject(fn (string $ruta): bool => str_ends_with($ruta, '.test.tsx'))
        ->filter(fn (string $ruta): bool => str_contains(textosDe($ruta), 'Ver convocatorias abiertas'))
        ->values();

    expect(Route::has('portal.index'))->toBeTrue()
        ->and($conEnlace)->not->toBeEmpty();

    foreach ($conEnlace as $ruta) {
        $codigo = File::get($ruta);

        expect($codigo)->toMatch("#from '@/routes/portal'#")
            ->and($codigo)->toContain('portal.index()');
    }
});

test('la landing sigue respondiendo 200 sin sesión', function () {
    $this->get(route('home'))->assertOk();
});
