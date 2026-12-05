<?php

namespace App\Http\Controllers;

use App\Services\AlmacenDeDocumentos;
use App\Services\CatalogoDeConvocatorias;
use Illuminate\Http\RedirectResponse;

/**
 * Descarga pública de bases, formatos y adjuntos de comunicados (FR-016, R-68): una redirección
 * a la URL temporal de 5 minutos del disco `archivos`. El PDF no pasa por PHP (Regla 4) y la
 * redirección no se guarda en ninguna caché (`no-store`). Un borrador, un documento ajeno, uno
 * no verificado o uno reemplazado responden el mismo 404 que uno inexistente.
 */
class DocumentoPublicoController extends Controller
{
    public function __invoke(string $municipalidad, string $convocatoria, string $documento, CatalogoDeConvocatorias $catalogo, AlmacenDeDocumentos $almacen): RedirectResponse
    {
        $descargable = $catalogo->documento($municipalidad, (int) $convocatoria, (int) $documento);

        abort_if($descargable === null, 404);

        return redirect()->away($almacen->urlDeDescarga($descargable->clave, $descargable->nombre))->header('Cache-Control', 'no-store');
    }
}
