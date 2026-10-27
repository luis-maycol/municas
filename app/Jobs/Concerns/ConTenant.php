<?php

namespace App\Jobs\Concerns;

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Jobs\Middleware\AplicarContextoDeTenant;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Closure;

/**
 * Contexto de tenant de jobs y notificaciones en cola (FR-015a, Regla 5, R-03). Dos formas
 * válidas: `tenantId` con valor (se fija esa municipalidad) o `tenantId` nulo con
 * `contextoGlobal = true` declarado al construir (se ejecuta dentro de sinAislamiento()).
 * Un `tenantId` nulo sin esa declaración falla cerrado con ContextoDeTenantNoDefinidoException.
 */
trait ConTenant
{
    public ?int $tenantId = null;

    public bool $contextoGlobal = false;

    /**
     * Middleware de job; las notificaciones lo reciben con ($notifiable, $channel), que no usa.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new AplicarContextoDeTenant];
    }

    /**
     * Ejecuta el trabajo en su contexto y al terminar restaura el de quien lo despachó
     * (con la cola `sync`, la petición en curso).
     *
     * @template TResultado
     *
     * @param  Closure(): TResultado  $trabajo
     * @return TResultado
     */
    public function ejecutarEnSuContexto(Closure $trabajo): mixed
    {
        if ($this->tenantId === null && ! $this->contextoGlobal) {
            throw new ContextoDeTenantNoDefinidoException(static::class);
        }

        $municipalidadActual = app(MunicipalidadActual::class);
        $municipalidadAnterior = $municipalidadActual->obtener();

        try {
            if ($this->tenantId !== null) {
                $municipalidadActual->establecer(Municipalidad::query()->findOrFail($this->tenantId));

                return $trabajo();
            }

            $municipalidadActual->limpiar();

            return $municipalidadActual->sinAislamiento($trabajo);
        } finally {
            $municipalidadAnterior === null
                ? $municipalidadActual->limpiar()
                : $municipalidadActual->establecer($municipalidadAnterior);
        }
    }
}
