<?php

namespace App\Http\Middleware;

use App\Services\MunicipalidadActual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `contexto.global`. Va después de `rol:super_admin` en el grupo `/admin`: el Súper Admin
 * opera sobre todas las municipalidades dentro de un contexto global declarado (R-03).
 */
class ContextoGlobalDeSuperAdmin
{
    public function __construct(private readonly MunicipalidadActual $municipalidadActual) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->municipalidadActual->sinAislamiento(fn (): Response => $next($request));
    }
}
