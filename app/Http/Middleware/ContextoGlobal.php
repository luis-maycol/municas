<?php

namespace App\Http\Middleware;

use App\Services\MunicipalidadActual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `contexto.acotado`. Contexto global acotado a las rutas sin municipalidad (R-03):
 * el registro público, el desafío de doble factor y el grupo `/postulante` (declarado tras
 * `rol:postulante`). En cualquier otra ruta no hace nada.
 */
class ContextoGlobal
{
    /**
     * Lista cerrada de rutas de Fortify que consultan `users` sin pasar por el proveedor.
     *
     * @var list<string>
     */
    private const RUTAS = ['register.store', 'two-factor.login', 'two-factor.login.store'];

    private const MIDDLEWARE_DEL_POSTULANTE = 'rol:postulante';

    public function __construct(private readonly MunicipalidadActual $municipalidadActual) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->esRutaSinMunicipalidad($request)) {
            return $next($request);
        }

        return $this->municipalidadActual->sinAislamiento(fn (): Response => $next($request));
    }

    private function esRutaSinMunicipalidad(Request $request): bool
    {
        $ruta = $request->route();

        if ($ruta === null) {
            return false;
        }

        return in_array($ruta->getName(), self::RUTAS, true)
            || in_array(self::MIDDLEWARE_DEL_POSTULANTE, $ruta->gatherMiddleware(), true);
    }
}
