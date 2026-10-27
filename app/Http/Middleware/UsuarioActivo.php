<?php

namespace App\Http\Middleware;

use App\Listeners\RegistrarAutenticacionEnSesion;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `usuario.activo`. Va en el grupo `web`: en cada petición autenticada, sin caché,
 * expulsa al usuario desactivado o anonimizado y a toda sesión iniciada antes de
 * `sesiones_invalidadas_en` (FR-009, FR-014b, SC-007, R-05). Sin usuario no hace nada.
 */
class UsuarioActivo
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User) {
            return $next($request);
        }

        if ($usuario->desactivado_en !== null || $usuario->anonimizado_en !== null) {
            return $this->cerrarSesion($request, 'La cuenta está desactivada. Ante cualquier duda, la oficina de Recursos Humanos de la municipalidad puede revisarla.');
        }

        if ($this->sesionInvalidada($request, $usuario)) {
            return $this->cerrarSesion($request, 'La sesión se cerró por seguridad. Es necesario volver a iniciar sesión.');
        }

        return $next($request);
    }

    /**
     * Una sesión sin `municas.autenticado_en` se trata como anterior a cualquier fecha.
     */
    private function sesionInvalidada(Request $request, User $usuario): bool
    {
        if ($usuario->sesiones_invalidadas_en === null) {
            return false;
        }

        $autenticadoEn = $request->session()->get(RegistrarAutenticacionEnSesion::CLAVE_DE_SESION);

        if (! is_string($autenticadoEn)) {
            return true;
        }

        return Carbon::parse($autenticadoEn)->lt(Carbon::parse($usuario->sesiones_invalidadas_en));
    }

    private function cerrarSesion(Request $request, string $mensaje): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', $mensaje);
    }
}
