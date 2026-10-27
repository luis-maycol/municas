<?php

namespace App\Actions\Usuarios;

use App\Models\Municipalidad;
use App\Models\User;
use App\Services\Auditor;
use App\Services\LimitesDelPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Devuelve el acceso a un usuario desactivado (FR-009). Se trata como un alta (FR-005, R-08):
 * con el mismo `lockForUpdate()` sobre la fila de la `Municipalidad` que
 * `CrearUsuarioDeMunicipalidad`, consulta `LimitesDelPlan` antes de reactivar.
 */
class ReactivarUsuario
{
    public function __construct(
        private readonly LimitesDelPlan $limites,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @throws ValidationException si el plan ya alcanzó su límite de usuarios
     */
    public function ejecutar(User $usuario): User
    {
        return DB::transaction(function () use ($usuario): User {
            $municipalidad = Municipalidad::query()->lockForUpdate()->findOrFail($usuario->tenant_id);
            $usuario->refresh();

            if ($usuario->estaActivo()) {
                return $usuario;
            }

            if (! $this->limites->puedeCrearUsuario($municipalidad)) {
                throw ValidationException::withMessages(['plan' => $this->limites->motivoDeRechazo($municipalidad)]);
            }

            $usuario->forceFill(['desactivado_en' => null])->save();

            $this->auditor->registrar('usuario.reactivado', $usuario, ['rol' => $usuario->rol->value]);

            return $usuario;
        });
    }
}
