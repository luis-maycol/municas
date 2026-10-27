<?php

namespace App\Concerns;

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Aislamiento multitenant (Regla 1, R-03): Global Scope que falla cerrado y `tenant_id`
 * asignado al crear desde la municipalidad actual.
 *
 * En un contexto global declarado se exige `tenant_id` explícito, salvo que el modelo
 * sobrescriba admiteTenantNuloEnContextoGlobal() (Auditoria) o exigeTenantNulo()
 * (User postulante o super_admin).
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (self $modelo): void {
            $modelo->asignarTenantAlCrear();
        });
    }

    /**
     * @return BelongsTo<Municipalidad, $this>
     */
    public function municipalidad(): BelongsTo
    {
        return $this->belongsTo(Municipalidad::class, 'tenant_id');
    }

    /**
     * En contexto global, indica si una fila sin municipalidad es válida (acciones de plataforma).
     */
    public function admiteTenantNuloEnContextoGlobal(): bool
    {
        return false;
    }

    /**
     * Indica si la fila debe quedar sin municipalidad (cuentas globales).
     */
    public function exigeTenantNulo(): bool
    {
        return false;
    }

    protected function asignarTenantAlCrear(): void
    {
        $municipalidadActual = app(MunicipalidadActual::class);
        $tenantIdActual = $municipalidadActual->id();

        if ($tenantIdActual !== null) {
            $this->setAttribute('tenant_id', $tenantIdActual);

            return;
        }

        if (! $municipalidadActual->enContextoGlobal()) {
            throw new ContextoDeTenantNoDefinidoException(static::class);
        }

        $tenantId = $this->getAttribute('tenant_id');

        if ($this->exigeTenantNulo()) {
            if ($tenantId !== null) {
                throw new LogicException('Una cuenta global de '.static::class.' no puede pertenecer a una municipalidad.');
            }

            return;
        }

        if ($tenantId === null && ! $this->admiteTenantNuloEnContextoGlobal()) {
            throw new ContextoDeTenantNoDefinidoException(static::class);
        }
    }
}
