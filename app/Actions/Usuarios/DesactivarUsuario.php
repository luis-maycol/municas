<?php

namespace App\Actions\Usuarios;

use App\Enums\Rol;
use App\Models\User;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Desactiva a un usuario de personal: pierde el acceso desde su siguiente petición y su
 * historial se conserva (FR-009). La municipalidad nunca queda sin un RRHH activo: la
 * transacción bloquea con `lockForUpdate()` las filas de los RRHH activos del tenant antes de
 * decidir, de modo que dos desactivaciones simultáneas no dejan cero (R-12). No toca
 * convocatorias (Principio II).
 */
class DesactivarUsuario
{
    public const MENSAJE_ULTIMO_ADMINISTRADOR = 'La municipalidad debe conservar al menos un administrador de RRHH activo.';

    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @throws ValidationException si el actor se desactiva a sí mismo o si es el último RRHH activo
     */
    public function ejecutar(User $usuario, User $actor): User
    {
        if ($usuario->id === $actor->id) {
            throw ValidationException::withMessages(['usuario' => 'La cuenta propia no se puede desactivar.']);
        }

        return DB::transaction(function () use ($usuario): User {
            $rrhhActivos = self::bloquearRrhhActivos((int) $usuario->tenant_id);
            $usuario->refresh();

            if (! $usuario->estaActivo()) {
                return $usuario;
            }

            if ($usuario->rol === Rol::Rrhh && $rrhhActivos->diff([$usuario->id])->isEmpty()) {
                throw ValidationException::withMessages(['usuario' => self::MENSAJE_ULTIMO_ADMINISTRADOR]);
            }

            $usuario->forceFill(['desactivado_en' => $this->reloj->ahora()])->save();

            $this->auditor->registrar('usuario.desactivado', $usuario, ['rol' => $usuario->rol->value]);

            return $usuario;
        });
    }

    /**
     * Bloquea (FOR UPDATE, en el Primary) las filas de los RRHH activos del tenant y devuelve
     * sus IDs. Debe llamarse dentro de una transacción.
     *
     * @return Collection<int, int>
     */
    public static function bloquearRrhhActivos(int $tenantId): Collection
    {
        return User::query()
            ->where('tenant_id', $tenantId)
            ->where('rol', Rol::Rrhh)
            ->whereNull('desactivado_en')
            ->lockForUpdate()
            ->pluck('id');
    }
}
