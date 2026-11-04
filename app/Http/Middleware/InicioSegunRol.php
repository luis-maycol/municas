<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Va antes de `verified` en /dashboard y elige el inicio según el rol (FR-014, R-29):
 * - postulante ⇒ su perfil, donde puede trabajar aunque no haya verificado el correo (FR-012);
 * - Súper Admin con el correo verificado ⇒ el resumen de la plataforma (`admin.inicio`);
 * - personal de la municipalidad ⇒ sigue a /dashboard.
 *
 * Así el destino de Fortify (`home => /dashboard`) no cambia.
 */
class InicioSegunRol
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof User && $usuario->esPostulante()) {
            return redirect()->route('postulante.perfil.show');
        }

        // Sin verificar, `verified` lo lleva primero al aviso de verificación, como en la 001.
        if ($usuario instanceof User && $usuario->esSuperAdmin() && $usuario->hasVerifiedEmail()) {
            return redirect()->route('admin.inicio');
        }

        return $next($request);
    }
}
