<?php

namespace App\Services;

/**
 * Resultado de `FirmadorDocumental::sellar()`: el valor que se guarda en
 * `versiones_postulacion.sello` y se imprime en la constancia (R-88).
 */
final readonly class SelloDocumental
{
    public function __construct(public string $valor) {}
}
