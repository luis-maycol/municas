<?php

use Illuminate\Support\Facades\File;

/**
 * Sin SSR, las fuentes se descubren recién cuando React dibuja el texto y el cambio de fuente
 * desplaza el primer pantallazo (CLS 0,243 en escritorio). La landing las precarga desde el HTML.
 *
 * Se usa el Vite real (TestCase lo reemplaza por uno vacío) con un servidor de desarrollo
 * falso: con el archivo `hot`, `Vite::asset()` no necesita el manifiesto del build.
 */
beforeEach(function () {
    $this->publico = storage_path('framework/testing/publico-'.uniqid());
    File::ensureDirectoryExists($this->publico);
    File::put($this->publico.'/hot', 'http://vite.test');
    app()->usePublicPath($this->publico);

    $this->withVite();
});

afterEach(function () {
    File::deleteDirectory($this->publico);
});

test('la landing precarga las fuentes de su primer pantallazo', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    foreach ([
        'resources/fonts/public-sans-latin-400-normal.woff2' => 'all',
        'resources/fonts/public-sans-latin-500-normal.woff2' => '(min-width: 1024px)',
        'resources/fonts/public-sans-latin-600-normal.woff2' => 'all',
        'resources/fonts/public-sans-latin-800-normal.woff2' => 'all',
        'node_modules/@fontsource/instrument-serif/files/instrument-serif-latin-400-italic.woff2' => 'all',
    ] as $fuente => $medio) {
        expect($html)->toContain(
            '<link rel="preload" href="http://vite.test/'.$fuente.'" as="font" type="font/woff2" media="'.$medio.'" crossorigin>'
        );
    }

    expect(substr_count($html, 'as="font"'))->toBe(5);
});

test('las demás páginas no precargan las fuentes de la landing', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();

    expect($html)->not->toContain('as="font"');
});
