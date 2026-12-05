<?php

namespace App\Services;

use App\Enums\ClaveTextoLegal;

/**
 * Texto legal vigente tal como lo ve y lo acepta el postulante (R-89): con la razón social de la
 * municipalidad en lugar de `{municipalidad}` y el SHA-256 de ese texto rellenado, que es la
 * huella que se registra al aceptar.
 */
final readonly class TextoLegalRellenado
{
    public function __construct(
        public int $id,
        public ClaveTextoLegal $clave,
        public string $version,
        public string $titulo,
        public string $contenido,
        public string $sha256,
    ) {}
}
