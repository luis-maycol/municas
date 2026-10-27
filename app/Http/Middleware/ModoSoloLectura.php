<?php

namespace App\Http\Middleware;

use App\Enums\EstadoMunicipalidad;
use App\Models\Municipalidad;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `solo.lectura`. Va en el grupo `web`, después de `usuario.activo`: en cada petición
 * del personal, sin caché, lee del Primary el estado de la municipalidad del usuario (por su
 * `tenant_id`, no la de la ruta) (FR-004, FR-004c, SC-007, R-06).
 *
 * - Suspendida: los métodos no seguros responden 403, salvo las rutas de
 *   `config('municas.rutas_exentas')` (login, logout, doble factor y su confirmación de
 *   contraseña, verificación de correo) y las de `config('municas.rutas_seguridad_de_cuenta')`
 *   (cambiar la contraseña y gestionar las passkeys propias): la suspensión protege los
 *   datos de la municipalidad, no la seguridad de la cuenta. En una petición de Inertia no
 *   se responde con la página cruda del 403: se vuelve atrás con un toast de error y el
 *   mismo mensaje.
 * - De baja: se rechaza todo acceso del personal: se cierra su sesión y se le lleva al login
 *   con un aviso genérico que no revela la baja, como el inicio de sesión (T119).
 *
 * Sin usuario, con postulante o con Súper Admin (sin `tenant_id`) no hace nada.
 */
class ModoSoloLectura
{
    public const MENSAJE_SUSPENDIDA = 'La municipalidad está suspendida: solo se permite consultar.';

    public const AVISO_SESION_CERRADA = 'La sesión se cerró por seguridad. Es necesario volver a iniciar sesión.';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User || ! $usuario->esPersonal() || $usuario->tenant_id === null) {
            return $next($request);
        }

        $estado = Municipalidad::query()->useWritePdo()->whereKey($usuario->tenant_id)->first(['id', 'estado'])?->estado;

        if ($estado === EstadoMunicipalidad::DeBaja) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', self::AVISO_SESION_CERRADA);
        }

        if ($estado === EstadoMunicipalidad::Suspendida && ! $request->isMethodSafe() && ! $this->esRutaExenta($request)) {
            if ($request->header('X-Inertia') === null) {
                abort(403, self::MENSAJE_SUSPENDIDA);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => self::MENSAJE_SUSPENDIDA]);

            return back();
        }

        return $next($request);
    }

    private function esRutaExenta(Request $request): bool
    {
        $nombre = $request->route()?->getName();

        if ($nombre === null) {
            return false;
        }

        /** @var list<string> $rutasExentas */
        $rutasExentas = config('municas.rutas_exentas');

        /** @var list<string> $rutasDeSeguridad */
        $rutasDeSeguridad = config('municas.rutas_seguridad_de_cuenta');

        return Str::is([...$rutasExentas, ...$rutasDeSeguridad], $nombre);
    }
}
