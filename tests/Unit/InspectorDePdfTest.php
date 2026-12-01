<?php

use App\Services\InspectorDePdf;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T385: InspectorDePdf extraído de VerificarDocumento (R-87).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * PDF mínimo armado en la prueba: un catálogo, el árbol de páginas y `$paginas` objetos
 * `/Type /Page` (con y sin espacio), más lo que se agregue antes del fin.
 */
function pdfConPaginas(int $paginas, string $extra = '', bool $conFin = true): string
{
    $objetos = "%PDF-1.7\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Count {$paginas} >> endobj\n";

    for ($indice = 0; $indice < $paginas; $indice++) {
        $objetos .= ($indice + 3).' 0 obj << '.($indice % 2 === 0 ? '/Type /Page' : '/Type/Page')." /Parent 2 0 R >> endobj\n";
    }

    return $objetos.$extra.($conFin ? "trailer << /Root 1 0 R >>\n%%EOF\n" : "trailer << /Root 1 0 R >>\n");
}

/**
 * Guarda el contenido en el disco `archivos` y lo inspecciona.
 */
function inspeccionDe(string $contenido): mixed
{
    Storage::disk('archivos')->put('tenants/1/convocatorias/2/prueba.pdf', $contenido);

    return app(InspectorDePdf::class)->inspeccionar('tenants/1/convocatorias/2/prueba.pdf');
}

test('un PDF válido tiene cabecera y fin válidos, su SHA-256 y sus páginas contadas', function () {
    $contenido = pdfConPaginas(3);
    $inspeccion = inspeccionDe($contenido);

    expect($inspeccion->tamano)->toBe(strlen($contenido))
        ->and($inspeccion->sha256)->toBe(hash('sha256', $contenido))
        ->and($inspeccion->cabecera_valida)->toBeTrue()
        ->and($inspeccion->fin_valido)->toBeTrue()
        ->and($inspeccion->cifrado)->toBeFalse()
        ->and($inspeccion->paginas)->toBe(3);
});

test('las páginas se cuentan bien aunque un objeto quede partido entre dos bloques de 1 MB', function (string $antesDelCorte, string $despuesDelCorte) {
    $relleno = str_repeat('x', 1048576 - strlen("%PDF-1.7\n") - strlen($antesDelCorte));
    $contenido = "%PDF-1.7\n".$relleno.$antesDelCorte.$despuesDelCorte."9 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
    $inspeccion = inspeccionDe($contenido);

    expect($inspeccion->paginas)->toBe(1)
        ->and($inspeccion->sha256)->toBe(hash('sha256', $contenido));
})->with([
    'una página partida' => ['3 0 obj << /Type', " /Page >> endobj\n4 0 obj << /Type /Pages >> endobj\n"],
    'el árbol partido justo antes de la s' => ['4 0 obj << /Type /Page', "s >> endobj\n3 0 obj << /Type /Page >> endobj\n"],
]);

test('sin %%EOF el fin no es válido', function () {
    expect(inspeccionDe(pdfConPaginas(1, conFin: false))->fin_valido)->toBeFalse();
});

test('con /Encrypt el PDF está cifrado', function () {
    expect(inspeccionDe(pdfConPaginas(1, "9 0 obj << /Filter /Standard /V 2 >> endobj\ntrailer << /Encrypt 9 0 R >>\n"))->cifrado)->toBeTrue();
});

test('un JPEG tiene la cabecera inválida', function () {
    $inspeccion = inspeccionDe("\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9");

    expect($inspeccion->cabecera_valida)->toBeFalse()
        ->and($inspeccion->fin_valido)->toBeFalse();
});

test('un PDF con object streams no tiene páginas contadas', function () {
    $contenido = "%PDF-1.7\n1 0 obj << /Type /ObjStm /N 3 /First 20 /Filter /FlateDecode /Length 80 >> stream\nxxxx\nendstream endobj\n%%EOF\n";

    expect(inspeccionDe($contenido)->paginas)->toBeNull();
});

test('un objeto inexistente devuelve null', function () {
    expect(app(InspectorDePdf::class)->inspeccionar('tenants/1/convocatorias/2/no-existe.pdf'))->toBeNull();
});
