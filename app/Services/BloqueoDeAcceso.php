<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * Bloqueo temporal tras fallos consecutivos de acceso (FR-014c, R-15), con el almacén de
 * caché de los limitadores de Laravel. Las claves son las mismas del limitador de 5 por
 * minuto: `correo|IP` en el login y `login.id|IP` en el desafío de doble factor (esa petición
 * no trae correo; Fortify guarda `login.id` en la sesión al validar la contraseña).
 */
class BloqueoDeAcceso
{
    public const LOGIN = 'login';

    public const DESAFIO = 'desafio';

    private const FALLOS_PARA_BLOQUEAR = 10;

    private const SEGUNDOS_DE_BLOQUEO = 15 * 60;

    /** La caché necesita un vencimiento: la cuenta de fallos se olvida una hora después del primero. */
    private const SEGUNDOS_DE_CONTEO = 60 * 60;

    public static function claveDeLogin(Request $request): string
    {
        $correo = $request->input(Fortify::username());

        return self::clave(is_string($correo) ? $correo : '', (string) $request->ip());
    }

    public static function claveDeDesafio(Request $request): string
    {
        $loginId = $request->session()->get('login.id');

        return (is_scalar($loginId) ? (string) $loginId : '').'|'.$request->ip();
    }

    /**
     * Cuenta un fallo; al llegar al décimo seguido, bloquea la clave 15 minutos.
     *
     * @param  self::LOGIN|self::DESAFIO  $tipo
     */
    public function registrarFallo(string $tipo, string $clave): void
    {
        $fallos = RateLimiter::hit($this->llaveDeFallos($tipo, $clave), self::SEGUNDOS_DE_CONTEO);

        if ($fallos >= self::FALLOS_PARA_BLOQUEAR) {
            RateLimiter::clear($this->llaveDeFallos($tipo, $clave));
            RateLimiter::hit($this->llaveDeBloqueo($tipo, $clave), self::SEGUNDOS_DE_BLOQUEO);
        }
    }

    /**
     * Un acceso exitoso reinicia la cuenta de fallos del login y del desafío de ese usuario.
     */
    public function reiniciar(User $usuario, string $ip): void
    {
        RateLimiter::clear($this->llaveDeFallos(self::LOGIN, self::clave((string) $usuario->email, $ip)));
        RateLimiter::clear($this->llaveDeFallos(self::DESAFIO, $usuario->getAuthIdentifier().'|'.$ip));
    }

    /**
     * Segundos que faltan para que termine el bloqueo de la clave; 0 si no está bloqueada.
     *
     * @param  self::LOGIN|self::DESAFIO  $tipo
     */
    public function segundosRestantes(string $tipo, string $clave): int
    {
        $llave = $this->llaveDeBloqueo($tipo, $clave);

        return RateLimiter::tooManyAttempts($llave, 1) ? max(1, RateLimiter::availableIn($llave)) : 0;
    }

    private static function clave(string $correo, string $ip): string
    {
        return Str::transliterate(Str::lower($correo)).'|'.$ip;
    }

    private function llaveDeFallos(string $tipo, string $clave): string
    {
        return "fallos-de-acceso:{$tipo}:{$clave}";
    }

    private function llaveDeBloqueo(string $tipo, string $clave): string
    {
        return "bloqueo-de-acceso:{$tipo}:{$clave}";
    }
}
