<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Va antes de `verified` en /dashboard: el inicio del postulante es su perfil, donde puede
 * trabajar aunque no haya verificado el correo (FR-012). Al personal lo deja pasar.
 */
class PostulanteAlPerfil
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

        return $next($request);
    }
}
