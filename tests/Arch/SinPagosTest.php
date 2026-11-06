<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

test('ninguna ruta ni nombre de ruta habla de pagos, cobros, facturación ni SIAF', function () {
    $prohibidas = ['pago', 'cobro', 'factura', 'checkout', 'payment', 'billing', 'siaf'];

    $encontradas = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn ($ruta): array => array_filter([$ruta->uri(), $ruta->getName()]))
        ->filter(fn (string $texto): bool => collect($prohibidas)->contains(fn (string $palabra): bool => str_contains(mb_strtolower($texto), $palabra)))
        ->unique()
        ->values()
        ->all();

    expect($encontradas)->toBe([]);
});

test('composer.json y package.json no declaran paquetes de pagos ni de facturación', function () {
    $prohibidos = ['laravel/cashier', 'stripe', 'culqi', 'mercadopago', 'izipay', 'niubiz', 'nubefact', 'paypal', 'payu'];

    $composer = json_decode(File::get(base_path('composer.json')), true);
    $npm = json_decode(File::get(base_path('package.json')), true);

    $paquetes = array_keys([
        ...$composer['require'] ?? [],
        ...$composer['require-dev'] ?? [],
        ...$npm['dependencies'] ?? [],
        ...$npm['devDependencies'] ?? [],
    ]);

    $encontrados = collect($paquetes)
        ->filter(fn (string $paquete): bool => collect($prohibidos)->contains(fn (string $palabra): bool => str_contains(mb_strtolower($paquete), $palabra)))
        ->values()
        ->all();

    expect($paquetes)->not->toBeEmpty()
        ->and($encontrados)->toBe([]);
});
