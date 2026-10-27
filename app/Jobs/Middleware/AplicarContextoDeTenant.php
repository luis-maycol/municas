<?php

namespace App\Jobs\Middleware;

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use Closure;
use Illuminate\Notifications\SendQueuedNotifications;

/**
 * Middleware de cola de ConTenant: ejecuta el job (o la notificación que envuelve
 * SendQueuedNotifications) en su contexto de tenant. No guarda estado: lee `tenantId` y
 * `contextoGlobal` del trabajo ya deserializado. Sin ConTenant falla cerrado (R-03).
 */
class AplicarContextoDeTenant
{
    /**
     * Process the queued job.
     *
     * @param  Closure(object): void  $next
     */
    public function handle(object $job, Closure $next): void
    {
        $trabajo = $job instanceof SendQueuedNotifications ? $job->notification : $job;

        if (! method_exists($trabajo, 'ejecutarEnSuContexto')) {
            throw new ContextoDeTenantNoDefinidoException($trabajo::class);
        }

        $trabajo->ejecutarEnSuContexto(fn () => $next($job));
    }
}
