<?php

namespace App\Http\Middleware;

use App\Models\Municipalidad;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `municipalidad`. Único punto de resolución del tenant (FR-002b, R-02): corre antes de
 * `SubstituteBindings`, así que lee el slug crudo de `{municipalidad}`, deja el modelo como
 * parámetro de la ruta y fija `MunicipalidadActual`. Un slug inexistente o ajeno al personal
 * autenticado responde 404 (FR-015).
 */
class ResolverMunicipalidad
{
    public function __construct(private readonly MunicipalidadActual $municipalidadActual) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $ruta = $request->route();
        $slug = $ruta?->parameter('municipalidad');

        if ($ruta === null || ! is_string($slug)) {
            abort(404);
        }

        $municipalidad = Municipalidad::query()->where('slug', $slug)->first();

        if ($municipalidad === null) {
            abort(404);
        }

        $usuario = $request->user();

        if ($usuario instanceof User && $usuario->esPersonal() && $usuario->tenant_id !== $municipalidad->id) {
            abort(404);
        }

        $ruta->setParameter('municipalidad', $municipalidad);
        $this->municipalidadActual->establecer($municipalidad);

        return $next($request);
    }
}
