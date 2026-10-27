<?php

namespace App\Exceptions;

use DomainException;
use Throwable;

/**
 * La invitación no puede aceptarse (FR-007, R-04). Usada, vencida, reemplazada o inexistente
 * reciben el mismo mensaje neutro, que no distingue la causa a terceros.
 */
class InvitacionRechazadaException extends DomainException
{
    public static function invalida(): self
    {
        return new self('Invitación inválida, usada o vencida.');
    }

    /**
     * El correo se registró en MuniCAS después de emitir la invitación. Quien tiene el token
     * es el dueño del correo, así que el mensaje no revela nada a terceros.
     */
    public static function correoConCuenta(?Throwable $causa = null): self
    {
        return new self('Este correo ya tiene una cuenta en MuniCAS. Hace falta una nueva invitación con otro correo.', 0, $causa);
    }
}
