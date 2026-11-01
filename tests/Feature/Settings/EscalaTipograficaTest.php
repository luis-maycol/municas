<?php

use Illuminate\Support\Facades\File;

/**
 * Escala tipográfica 1.3.x (docs/design.md): las pantallas usan las utilidades
 * text-cuerpo, text-etiqueta, text-ayuda, text-celda, text-menu, text-titulo-tarjeta
 * y text-titulo-pagina, nunca los tamaños genéricos de Tailwind. Las únicas
 * excepciones son las que permite la guía: insignias y títulos de sección del menú.
 */
test('las pantallas no usan tamaños de texto genéricos fuera de las excepciones de la guía', function () {
    $archivos = collect(File::allFiles(resource_path('js')))
        ->filter(fn ($archivo) => $archivo->getExtension() === 'tsx'
            && ! str_ends_with($archivo->getFilename(), '.test.tsx'));

    $encontrados = [];

    foreach ($archivos as $archivo) {
        $ruta = str_replace('\\', '/', $archivo->getRelativePathname());

        preg_match_all('/(?<![\w-])(?:[\w-]+:)*text-(?:xs|sm|base|lg|[2-9]?xl)(?![\w-])/', File::get($archivo->getPathname()), $coincidencias);

        foreach ($coincidencias[0] as $clase) {
            $encontrados[] = $ruta.': '.$clase;
        }
    }

    sort($encontrados);

    expect($encontrados)->toBe([
        // Títulos de sección del menú lateral, en mayúsculas (12 px permitidos por la guía).
        'components/nav-main.tsx: text-xs',
        // Insignias.
        'components/ui/badge.tsx: text-xs',
        // Sidebar: título de sección (SidebarGroupLabel) y contador (SidebarMenuBadge).
        'components/ui/sidebar.tsx: text-xs',
        'components/ui/sidebar.tsx: text-xs',
    ]);
});

test('el título de la configuración de la cuenta usa el tamaño de título de página', function () {
    $encabezado = File::get(resource_path('js/components/heading.tsx'));

    expect($encabezado)->toContain('text-titulo-pagina')
        ->and($encabezado)->toContain('text-titulo-tarjeta')
        ->and($encabezado)->not->toContain('text-xl');
});
