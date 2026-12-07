<?php

use App\Services\RenderizadorDePdf;

// Rojo esperado hasta T478: RenderizadorDePdf, extraído de GeneradorDeConstancia (R-104).
// Las pruebas de GeneradorDeConstancia (tests/Feature/Postulaciones/ConstanciaTest.php) siguen en
// verde con la misma salida.

/**
 * Documento de `$paginas` páginas A4, separadas con salto de página.
 */
function htmlDePaginas(int $paginas): string
{
    $cuerpo = collect(range(1, $paginas))
        ->map(fn (int $numero): string => '<div'.($numero < $paginas ? ' style="page-break-after: always"' : '').">Página de prueba {$numero}</div>")
        ->implode('');

    return "<html><body>{$cuerpo}</body></html>";
}

function paginasDelPdf(string $pdf): int
{
    return (int) preg_match_all('/\/Type\s*\/Page\b/', $pdf);
}

test('devuelve un PDF real, con una página por cada salto', function () {
    $pdf = app(RenderizadorDePdf::class)->pdf(htmlDePaginas(3));

    expect($pdf)->toStartWith('%PDF-')
        ->and(paginasDelPdf($pdf))->toBe(3);
});

test('con pie dibuja «Página X de Y» en cada página y no agrega páginas', function () {
    $renderizador = app(RenderizadorDePdf::class);
    $sinPie = $renderizador->pdf(htmlDePaginas(2));
    $conPie = $renderizador->pdf(htmlDePaginas(2), 'Acta curricular N.° 1');

    expect(paginasDelPdf($conPie))->toBe(2)
        ->and(strlen($conPie))->toBeGreaterThan(strlen($sinPie));
});

test('mantiene las opciones seguras de la constancia: sin carga remota, sin PHP ni JavaScript', function () {
    expect(RenderizadorDePdf::OPCIONES)->toMatchArray([
        'isRemoteEnabled' => false,
        'isPhpEnabled' => false,
        'isJavascriptEnabled' => false,
        'isFontSubsettingEnabled' => true,
        'defaultFont' => 'DejaVu Sans',
        'defaultPaperSize' => 'a4',
    ]);
});

test('el pie agrega la numeración con los marcadores de dompdf', function () {
    expect(RenderizadorDePdf::textoDelPie('Acta N.° 1 — huella ab12'))
        ->toBe('Acta N.° 1 — huella ab12 — Página {PAGE_NUM} de {PAGE_COUNT}');
});
