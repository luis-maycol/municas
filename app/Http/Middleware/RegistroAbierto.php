<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `registro.abierto`, en `POST /register` (FR-038a, SC-013, R-55). Con el registro de
 * postulantes cerrado corta la petición antes de validar: un envío directo no crea cuentas ni
 * recibe mensajes sobre el DNI o el correo. Se espera JSON: 403 con el aviso; si no, vuelve con
 * 303 a la página de registro, que muestra el mismo aviso.
 */
class RegistroAbierto
{
    public const AVISO = 'El registro de postulantes abrirá pronto';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (config('municas.registro_postulantes_abierto')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => self::AVISO], Response::HTTP_FORBIDDEN, [], JSON_UNESCAPED_UNICODE);
        }

        return redirect()->route('register', status: Response::HTTP_SEE_OTHER);
    }
}
