<?php

namespace App\Services;

use App\Models\Municipalidad;
use Closure;

/**
 * Único punto donde se resuelve el tenant (FR-002b, R-02). Se registra como `scoped`,
 * así que se limpia en cada petición y en cada job.
 */
class MunicipalidadActual
{
    private ?Municipalidad $municipalidad = null;

    private bool $contextoGlobal = false;

    public function establecer(Municipalidad $municipalidad): void
    {
        $this->municipalidad = $municipalidad;
    }

    public function obtener(): ?Municipalidad
    {
        return $this->municipalidad;
    }

    public function id(): ?int
    {
        return $this->municipalidad?->id;
    }

    public function limpiar(): void
    {
        $this->municipalidad = null;
    }

    /**
     * Indica si el código declaró un contexto global con sinAislamiento() y aún está dentro de él.
     */
    public function enContextoGlobal(): bool
    {
        return $this->contextoGlobal;
    }

    /**
     * Ejecuta el closure sin aislamiento entre municipalidades y restaura el contexto
     * anterior al salir, también si el closure lanza una excepción (R-03).
     * Solo puede llamarse desde la lista cerrada que vigila tests/Arch/AislamientoTest.php.
     *
     * @template TResultado
     *
     * @param  Closure(): TResultado  $callback
     * @return TResultado
     */
    public function sinAislamiento(Closure $callback): mixed
    {
        $contextoAnterior = $this->contextoGlobal;
        $this->contextoGlobal = true;

        try {
            return $callback();
        } finally {
            $this->contextoGlobal = $contextoAnterior;
        }
    }
}
