<?php

use Illuminate\Support\Facades\File;

/*
| Los formularios que suben un documento que se publica con un comunicado muestran el aviso
| «Este documento será público en el portal. No incluyas datos personales.» (FR-016): lo dibuja
| la subida común SubidaDeDocumentoPublico, que usan la prórroga, los adjuntos de comunicados y
| la cancelación. La lista crece con cada formulario nuevo de ese tipo.
*/
const FORMULARIOS_CON_DOCUMENTO_PUBLICO = [
    'resources/js/components/convocatorias/formulario-prorroga.tsx',
    'resources/js/components/convocatorias/comunicados-de-la-convocatoria.tsx',
    'resources/js/components/convocatorias/dialogo-de-cancelacion.tsx',
];

test('el aviso de documento público tiene el texto pedido', function () {
    expect(textosDe(resource_path('js/components/convocatorias/aviso-documento-publico.tsx')))
        ->toContain('Este documento será público en el portal. No incluyas datos personales.');
});

test('la subida de documentos públicos muestra el aviso', function () {
    $codigo = File::get(resource_path('js/components/convocatorias/subida-de-documento-publico.tsx'));

    expect($codigo)->toContain("from '@/components/convocatorias/aviso-documento-publico'")
        ->and($codigo)->toContain('<AvisoDocumentoPublico />');
});

test('cada formulario que sube un documento público usa la subida con el aviso', function (string $ruta) {
    $codigo = File::get(base_path($ruta));

    expect($codigo)->toContain("from '@/components/convocatorias/subida-de-documento-publico'")
        ->and($codigo)->toContain('<SubidaDeDocumentoPublico');
})->with(FORMULARIOS_CON_DOCUMENTO_PUBLICO);

test('ningún formulario sube un documento público sin la subida común', function () {
    $conTipoPublico = collect(File::allFiles(resource_path('js')))
        ->map(fn ($archivo): string => str_replace('\\', '/', substr($archivo->getPathname(), strlen(base_path()) + 1)))
        ->reject(fn (string $ruta): bool => str_contains($ruta, '.test.') || str_ends_with($ruta, 'subida-de-documento-publico.tsx'))
        ->filter(fn (string $ruta): bool => preg_match('/tipo="(sustento_prorroga|sustento_cancelacion|adjunto_comunicado)"/', File::get(base_path($ruta))) === 1)
        ->values()
        ->all();

    expect($conTipoPublico)->toEqualCanonicalizing(FORMULARIOS_CON_DOCUMENTO_PUBLICO);
});
