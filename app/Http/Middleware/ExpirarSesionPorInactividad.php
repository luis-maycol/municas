<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `sesion.inactividad`. Va en el grupo `web`: guarda en la propia sesión la marca de la
 * última petición autenticada (vale para cualquier driver; no lee `sessions.last_activity`) y
 * cierra la sesión del personal y del Súper Admin tras 60 minutos sin actividad, y la del
 * postulante tras 120 (FR-014e, R-19). Sin usuario no hace nada.
 *
 * El reloj es `REQUEST_TIME` de PHP y no `RelojDeBaseDeDatos`: no decide plazos de negocio
 * (la Regla 2 no aplica, R-19) y así no añade una consulta al Primary en cada petición.
 */
class ExpirarSesionPorInactividad
{
    public const CLAVE_DE_SESION = 'municas.ultima_actividad';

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

        $ahora = (int) $request->server('REQUEST_TIME');
        $ultimaActividad = $request->session()->get(self::CLAVE_DE_SESION);
        $minutos = $this->minutosPermitidos($usuario);

        if (is_int($ultimaActividad) && $ahora - $ultimaActividad > $minutos * 60) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('status', "La sesión se cerró tras {$minutos} minutos sin actividad. Es necesario volver a iniciar sesión.");
        }

        $request->session()->put(self::CLAVE_DE_SESION, $ahora);

        return $next($request);
    }

    private function minutosPermitidos(User $usuario): int
    {
        $clave = $usuario->esPostulante() ? 'municas.sesion_minutos_postulante' : 'municas.sesion_minutos_personal';

        return (int) config($clave);
    }
}
