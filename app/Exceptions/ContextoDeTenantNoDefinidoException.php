<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando un modelo con tenant se consulta o se crea sin municipalidad actual
 * ni contexto global declarado: el aislamiento falla cerrado (R-03).
 */
class ContextoDeTenantNoDefinidoException extends RuntimeException
{
    /**
     * @param  class-string  $modelo
     */
    public function __construct(public readonly string $modelo)
    {
        parent::__construct(
            "No hay una municipalidad definida para acceder a {$modelo}: establezca la municipalidad actual o declare un contexto global.",
        );
    }
}
