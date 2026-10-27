<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `doble.factor`. Va en el grupo `web`: el personal y el Súper Admin sin doble factor
 * confirmado solo pueden usar las rutas de `config('municas.rutas_exentas')`; cualquier otra
 * los lleva a configurarlo (FR-014, SC-005, R-05). Sin usuario o con postulante no hace nada.
 */
class ExigirDobleFactor
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User
            || $usuario->esPostulante()
            || $usuario->two_factor_confirmed_at !== null
            || $this->esRutaExenta($request)) {
            return $next($request);
        }

        return redirect()->route('security.edit')
            ->with('status', 'Es necesario configurar el doble factor de autenticación para continuar.');
    }

    private function esRutaExenta(Request $request): bool
    {
        $nombre = $request->route()?->getName();

        if ($nombre === null) {
            return false;
        }

        /** @var list<string> $rutasExentas */
        $rutasExentas = config('municas.rutas_exentas');

        return Str::is($rutasExentas, $nombre);
    }
}
