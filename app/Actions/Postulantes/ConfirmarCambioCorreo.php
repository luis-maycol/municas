<?php

namespace App\Actions\Postulantes;

use App\Models\CambioCorreo;
use App\Models\User;
use App\Notifications\CorreoAnteriorCambiado;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Confirma el correo nuevo con su token: solo el de la propia cuenta, sin confirmar y antes
 * de `vence_en` según la hora de la BD. Avisa al correo anterior (FR-010b).
 */
class ConfirmarCambioCorreo
{
    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    /**
     * @throws ValidationException si el token no es válido para esta cuenta o el correo ya está en uso
     */
    public function ejecutar(User $cuenta, string $token): void
    {
        $correoAnterior = DB::transaction(function () use ($cuenta, $token): ?string {
            $cambio = CambioCorreo::query()
                ->where('token_hash', hash('sha256', $token))
                ->where('user_id', $cuenta->id)
                ->whereNull('confirmado_en')
                ->where('vence_en', '>', $this->reloj->expresionAhora())
                ->lockForUpdate()
                ->first();

            if ($cambio === null) {
                throw ValidationException::withMessages([
                    'token' => 'El enlace para confirmar tu correo no es válido o ya venció. Pide el cambio de nuevo desde tu perfil.',
                ]);
            }

            if (User::query()->where('email', $cambio->email_nuevo)->exists()) {
                throw ValidationException::withMessages(['email' => 'Ese correo ya lo usa otra cuenta.']);
            }

            $ahora = $this->reloj->ahora();
            $correoAnterior = $cuenta->email;

            $cuenta->forceFill(['email' => $cambio->email_nuevo, 'email_verified_at' => $ahora])->save();
            $cambio->forceFill(['confirmado_en' => $ahora])->save();

            return $correoAnterior;
        });

        if ($correoAnterior !== null) {
            Notification::route('mail', $correoAnterior)->notify(new CorreoAnteriorCambiado);
        }
    }
}
