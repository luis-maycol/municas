<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `Cache-Control: no-store, private` en las respuestas con datos de postulantes, también en las
 * redirecciones a URL temporales y en el CSV (R-93): ni el navegador (tampoco al volver atrás
 * después de cerrar sesión) ni Cloudflare guardan nada.
 */
class SinCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $respuesta->headers->set('Cache-Control', 'no-store, private');

        return $respuesta;
    }
}
