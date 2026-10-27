<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `rol`, con roles variádicos (`rol:rrhh,evaluador`). Responde 403 si el rol del
 * usuario autenticado no está en la lista (FR-008, FR-011, FR-016).
 */
class EsRol
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User || ! in_array($usuario->rol->value, $roles, true)) {
            abort(403, 'Esta sección no está disponible para la cuenta actual.');
        }

        return $next($request);
    }
}
