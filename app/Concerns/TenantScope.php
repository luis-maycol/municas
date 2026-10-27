<?php

namespace App\Concerns;

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global Scope de BelongsToTenant que falla cerrado (R-03): filtra por la municipalidad actual,
 * no filtra dentro de un contexto global declarado y en cualquier otro caso lanza la excepción.
 *
 * @implements Scope<Model>
 */
class TenantScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $municipalidadActual = app(MunicipalidadActual::class);
        $tenantId = $municipalidadActual->id();

        if ($tenantId !== null) {
            $builder->where($model->qualifyColumn('tenant_id'), $tenantId);

            return;
        }

        if ($municipalidadActual->enContextoGlobal()) {
            return;
        }

        throw new ContextoDeTenantNoDefinidoException($model::class);
    }
}
