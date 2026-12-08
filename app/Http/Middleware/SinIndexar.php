<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `X-Robots-Tag: noindex, nofollow` en toda respuesta de la ruta (FR-028, R-107): la página de
 * resultados muestra nombres y no debe salir en los buscadores. Complementa la meta etiqueta de la
 * página, que no cubre las respuestas que no son HTML. `robots.txt` no cambia: un `Disallow`
 * impediría que los buscadores lean el `noindex`.
 */
class SinIndexar
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $respuesta->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $respuesta;
    }
}
