<?php

namespace App\Actions\Usuarios;

use App\Models\User;
use App\Notifications\DobleFactorRestablecido;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Restablece el doble factor de un usuario en una sola operación atómica (FR-014b, R-05):
 * limpia el secreto, los códigos de recuperación y la confirmación, fija
 * `sesiones_invalidadas_en` (las sesiones abiertas las cierra `UsuarioActivo` en su siguiente
 * petición, con cualquier driver de sesión) y rota `remember_token`. Audita y avisa por correo;
 * no altera el rol ni el estado, así que no afecta la regla del último administrador (FR-009).
 * Quién puede hacerlo lo decide `UserPolicy::restablecerDobleFactor`.
 */
class RestablecerDobleFactor
{
    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @throws ValidationException si el actor intenta restablecer su propio doble factor
     */
    public function ejecutar(User $usuario, User $actor): User
    {
        if ($usuario->id === $actor->id) {
            throw ValidationException::withMessages(['usuario' => 'El doble factor propio no se puede restablecer desde aquí.']);
        }

        return DB::transaction(function () use ($usuario): User {
            $usuario->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'sesiones_invalidadas_en' => $this->reloj->ahora(),
                'remember_token' => Str::random(60),
            ])->save();

            $this->auditor->registrar('doble_factor.restablecido', $usuario, ['rol' => $usuario->rol->value]);

            $usuario->notify(new DobleFactorRestablecido($usuario));

            return $usuario;
        });
    }
}
