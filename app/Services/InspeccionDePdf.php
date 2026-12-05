<?php

namespace App\Services;

/**
 * Resultado de `InspectorDePdf::inspeccionar()` (R-87): tamaño real, SHA-256, si empieza con
 * `%PDF-`, si tiene `%%EOF` en su último kilobyte, si tiene `/Encrypt` y las páginas contadas
 * (nulas cuando no se pueden ver, p. ej. con object streams).
 */
final readonly class InspeccionDePdf
{
    public function __construct(
        public int $tamano,
        public string $sha256,
        public bool $cabecera_valida,
        public bool $fin_valido,
        public bool $cifrado,
        public ?int $paginas,
    ) {}
}
