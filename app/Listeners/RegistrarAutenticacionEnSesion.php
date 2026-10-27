<?php

namespace App\Listeners;

use App\Services\RelojDeBaseDeDatos;
use Illuminate\Auth\Events\Login;

/**
 * Guarda en la sesión el momento del inicio de sesión. `UsuarioActivo` lo compara con
 * `users.sesiones_invalidadas_en` para cerrar las sesiones anteriores a un restablecimiento
 * sin leer la tabla `sessions` (R-05).
 */
class RegistrarAutenticacionEnSesion
{
    public const CLAVE_DE_SESION = 'municas.autenticado_en';

    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    public function handle(Login $event): void
    {
        session()->put(self::CLAVE_DE_SESION, $this->reloj->ahora()->toISOString());
    }
}
