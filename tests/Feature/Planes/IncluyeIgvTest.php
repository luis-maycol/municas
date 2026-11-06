<?php

use Illuminate\Support\Facades\File;

/**
 * Lugares donde se muestra un precio y que FR-001b nombra (landing, «Mi plan», gestión de
 * planes, aprobación de cambio de plan, resumen) más el correo de resolución.
 */
const ARCHIVOS_CON_PRECIO = [
    'resources/js/components/landing/tarjeta-de-plan.tsx',
    'resources/js/pages/rrhh/plan/show.tsx',
    'resources/js/pages/admin/planes/index.tsx',
    'resources/js/components/plan-formulario.tsx',
    'resources/js/pages/admin/cambios-plan/index.tsx',
    'resources/js/pages/admin/inicio.tsx',
    'app/Notifications/CambioPlanResuelto.php',
];

/**
 * Los de ARCHIVOS_CON_PRECIO que llaman al formateador: el formulario de planes recibe soles
 * escritos por el Súper Admin y no formatea, así que no está en la lista.
 */
const ARCHIVOS_CON_PRECIO_QUE_FORMATEAN = [
    'resources/js/components/landing/tarjeta-de-plan.tsx',
    'resources/js/pages/rrhh/plan/show.tsx',
    'resources/js/pages/admin/planes/index.tsx',
    'resources/js/pages/admin/cambios-plan/index.tsx',
    'resources/js/pages/admin/inicio.tsx',
    'app/Notifications/CambioPlanResuelto.php',
];

/**
 * Archivos que muestran precios con el formato en soles pero no son pantallas de precios de
 * FR-001b, con el motivo de la exclusión (decisión del usuario en T219).
 */
const EXCLUIDOS_DE_INCLUYE_IGV = [
    // Registro histórico de antes y después, fuera de FR-001b: los pares muestran «S/ 1,680.00»
    // tal cual (T221) y la página de auditoría lleva una nota única «Los montos en soles incluyen IGV».
    'app/Http/Controllers/Admin/AuditoriaController.php' => 'resources/js/pages/admin/auditoria/index.tsx',
];

/**
 * Textos del archivo sin comentarios y con los espacios normalizados: el formateador puede
 * partir «incluye IGV» en dos líneas de JSX.
 */
function textosNormalizadosDe(string $ruta): string
{
    return (string) preg_replace('/\s+/u', ' ', textosDe(base_path($ruta)));
}

/**
 * Código del archivo sin comentarios, para saber si llama a una función de mostrar precios.
 */
function codigoSinComentarios(string $ruta): string
{
    $contenido = File::get(base_path($ruta));

    if (str_ends_with($ruta, '.php')) {
        return collect(token_get_all($contenido))
            ->reject(fn ($token) => is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true))
            ->map(fn ($token) => is_array($token) ? $token[1] : $token)
            ->implode('');
    }

    return (string) preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $contenido);
}

/**
 * Archivos de `resources/js` y `app` que llaman a una función que muestra un precio en soles
 * (`formatearSoles*` o `FormatoDeSoles::formatear*`), sin pruebas ni las propias definiciones.
 *
 * @return list<string>
 */
function archivosQueMuestranSoles(): array
{
    $definiciones = ['resources/js/lib/moneda.ts', 'app/Services/FormatoDeSoles.php'];

    return collect([...File::allFiles(resource_path('js')), ...File::allFiles(app_path())])
        ->map(fn ($archivo) => str_replace('\\', '/', substr($archivo->getPathname(), strlen(base_path()) + 1)))
        ->filter(fn (string $ruta) => preg_match('/\.(tsx?|php)$/', $ruta) === 1)
        ->reject(fn (string $ruta) => str_contains($ruta, '.test.') || in_array($ruta, $definiciones, true))
        ->filter(fn (string $ruta) => preg_match('/\bformatearSoles\w*\s*\(|FormatoDeSoles::formatear\w*\s*\(/', codigoSinComentarios($ruta)) === 1)
        ->values()
        ->all();
}

test('«incluye IGV» aparece en cada lugar de FR-001b que muestra un precio', function (string $ruta) {
    expect(base_path($ruta))->toBeFile()
        ->and(textosNormalizadosDe($ruta))->toContain('incluye IGV');
})->with(ARCHIVOS_CON_PRECIO);

test('cada archivo que muestra un precio con el formato en soles dice también «incluye IGV»', function () {
    $archivos = archivosQueMuestranSoles();

    $sinIgv = collect($archivos)
        ->reject(fn (string $ruta) => array_key_exists($ruta, EXCLUIDOS_DE_INCLUYE_IGV))
        ->reject(fn (string $ruta) => str_contains(textosNormalizadosDe($ruta), 'incluye IGV'))
        ->values()
        ->all();

    expect($archivos)->toContain(...ARCHIVOS_CON_PRECIO_QUE_FORMATEAN)
        ->and($sinIgv)->toBe([]);
});

test('cada exclusión sigue mostrando soles y su página lleva la nota única de IGV', function () {
    $archivos = archivosQueMuestranSoles();

    foreach (EXCLUIDOS_DE_INCLUYE_IGV as $ruta => $pagina) {
        expect($archivos)->toContain($ruta)
            ->and(textosNormalizadosDe($pagina))->toContain('Los montos en soles incluyen IGV');
    }
});
