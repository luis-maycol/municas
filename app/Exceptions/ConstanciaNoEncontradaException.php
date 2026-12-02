<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * La verificación pública no encontró una constancia con ese código (FR-024). Responde 404 como
 * cualquier recurso inexistente, pero su página explica qué se buscó. El mensaje es el mismo para
 * un código inexistente, de otra municipalidad o sin versiones enviadas: no revela cuál ocurrió.
 */
class ConstanciaNoEncontradaException extends NotFoundHttpException
{
    public const string MENSAJE = 'No encontramos una constancia con ese código.';

    public function __construct()
    {
        parent::__construct(self::MENSAJE);
    }
}
