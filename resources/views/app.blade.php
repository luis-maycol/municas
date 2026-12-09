<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="color-scheme" content="light">

        {{-- Fondo del documento antes de cargar app.css (solo tema claro, docs/design.md) --}}
        <style>
            html {
                background-color: #f5f7fa;
                color-scheme: light;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        {{--
            Sin SSR, el navegador descubre las fuentes recién cuando React dibuja el texto: llegan
            después del primer pintado y el cambio de fuente desplaza el primer pantallazo (CLS).
            Se precargan las que usa el primer pantallazo de la landing (a 412 y 1350 px); el peso
            500 solo lo usan los enlaces de la barra, que aparecen desde 1024 px.
        --}}
        @if ($page['component'] === 'landing')
            @foreach ([
                'resources/fonts/public-sans-latin-400-normal.woff2' => 'all',
                'resources/fonts/public-sans-latin-500-normal.woff2' => '(min-width: 1024px)',
                'resources/fonts/public-sans-latin-600-normal.woff2' => 'all',
                'resources/fonts/public-sans-latin-800-normal.woff2' => 'all',
                'node_modules/@fontsource/instrument-serif/files/instrument-serif-latin-400-italic.woff2' => 'all',
            ] as $fuente => $medio)
                <link rel="preload" href="{{ Vite::asset($fuente) }}" as="font" type="font/woff2" media="{{ $medio }}" crossorigin>
            @endforeach
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            {{-- Sin SSR, las páginas de error llevan su título y su explicación desde el servidor --}}
            <title>{{ $page['props']['paginaDeError']['titulo'] ?? config('app.name', 'MuniCAS') }}</title>
            {{-- Resultados con nombres: ningún buscador los indexa, ni siquiera antes de que cargue React (FR-028) --}}
            @if ($page['component'] === 'portal/resultados')
                <meta name="robots" content="noindex, nofollow" data-inertia="robots">
            @endif
            @isset($page['props']['paginaDeError']['explicacion'])
                <meta name="description" content="{{ $page['props']['paginaDeError']['explicacion'] }}">
            @endisset
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
