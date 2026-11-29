<?php

use App\Models\DocumentoConvocatoria;
use App\Services\AlmacenDeDocumentos;
use Illuminate\Support\Facades\Storage;

/*
| En producción (R2) la URL temporal debe pedir que el PDF se abra en el navegador, no que se
| descargue: R2 responde con las cabeceras `response-content-*` firmadas en la URL (R-68).
| El disco es S3 con credenciales ficticias: firmar no hace ninguna petición.
*/

beforeEach(function () {
    Storage::set('archivos', Storage::build([
        'driver' => 's3',
        'key' => 'clave-ficticia',
        'secret' => 'secreto-ficticio',
        'region' => 'auto',
        'bucket' => 'municas-archivos',
        'endpoint' => 'https://cuenta-ficticia.r2.cloudflarestorage.com',
        'use_path_style_endpoint' => true,
    ]));
});

/**
 * Parámetros de la URL temporal de descarga de un documento con ese nombre visible.
 *
 * @return array<string, string>
 */
function parametrosDeDescarga(string $nombre): array
{
    $documento = (new DocumentoConvocatoria)->forceFill([
        'nombre' => $nombre,
        'clave' => 'tenants/1/convocatorias/2/0b6f7c3e-1f7a-4c3b-9a55-4a1f2b3c4d5e.pdf',
    ]);

    parse_str((string) parse_url(app(AlmacenDeDocumentos::class)->urlDeDescarga($documento), PHP_URL_QUERY), $parametros);

    return $parametros;
}

test('la URL firmada pide abrir el PDF en línea con su nombre visible', function () {
    $parametros = parametrosDeDescarga('Bases de la convocatoria');

    expect($parametros['response-content-type'])->toBe('application/pdf')
        ->and($parametros['response-content-disposition'])->toBe('inline; filename="Bases de la convocatoria.pdf"')
        ->and($parametros['X-Amz-SignedHeaders'])->toBe('host')
        ->and($parametros)->toHaveKey('X-Amz-Signature');
});

test('un nombre con tildes, comillas o barras se sanea y se codifica según RFC 6266', function () {
    $parametros = parametrosDeDescarga("Fe de erratas N.° 1 \"Año\" 2026/27\r\n");

    expect($parametros['response-content-disposition'])->toBe(
        'inline; filename="Fe de erratas N. 1 Ano 2026-27.pdf"; filename*=UTF-8\'\'Fe%20de%20erratas%20N.%C2%B0%201%20A%C3%B1o%202026-27.pdf',
    );
});
