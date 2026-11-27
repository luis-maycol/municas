<?php

use Illuminate\Support\Facades\File;

/*
| Los formularios que suben un documento que se publica con un comunicado muestran el aviso
| «Este documento será público en el portal. No incluyas datos personales.» (FR-016). La lista
| crece con cada formulario nuevo de ese tipo.
*/
const FORMULARIOS_CON_DOCUMENTO_PUBLICO = [
    'resources/js/components/convocatorias/formulario-prorroga.tsx',
];

test('el aviso de documento público tiene el texto pedido', function () {
    expect(textosDe(resource_path('js/components/convocatorias/aviso-documento-publico.tsx')))
        ->toContain('Este documento será público en el portal. No incluyas datos personales.');
});

test('cada formulario que sube un documento público muestra el aviso', function (string $ruta) {
    $codigo = File::get(base_path($ruta));

    expect($codigo)->toContain("from '@/components/convocatorias/aviso-documento-publico'")
        ->and($codigo)->toContain('<AvisoDocumentoPublico />');
})->with(FORMULARIOS_CON_DOCUMENTO_PUBLICO);
