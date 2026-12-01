<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lee del Primary durante toda la petición (Regla 6, R-90, R-94): el estado de una postulación,
 * los envíos y la decisión «ya cerró» no pueden salir de una réplica atrasada justo al cierre.
 * Al terminar, la conexión vuelve a leer de la réplica.
 */
class LeerDelPrimary
{
    public function handle(Request $request, Closure $next): Response
    {
        DB::connection()->useWriteConnectionWhenReading();

        try {
            return $next($request);
        } finally {
            DB::connection()->useWriteConnectionWhenReading(false);
        }
    }
}
