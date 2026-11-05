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

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            {{-- Sin SSR, las páginas de error llevan su título y su explicación desde el servidor --}}
            <title>{{ $page['props']['paginaDeError']['titulo'] ?? config('app.name', 'MuniCAS') }}</title>
            @isset($page['props']['paginaDeError']['explicacion'])
                <meta name="description" content="{{ $page['props']['paginaDeError']['explicacion'] }}">
            @endisset
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
