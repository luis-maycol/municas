<?php

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\User;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Crea la cuenta de un Súper Admin y le envía el enlace de Fortify para definir su contraseña.
 * El correo queda verificado porque `/admin` exige `verified` y el restablecimiento no verifica
 * el correo; el 2FA se exige en el primer ingreso por `doble.factor` (R-13, FR-011).
 */
#[Signature('municas:crear-super-admin {email : Correo del nuevo Súper Admin}')]
#[Description('Crea una cuenta de Súper Admin y envía el enlace para definir su contraseña')]
class CrearSuperAdmin extends Command
{
    public function handle(MunicipalidadActual $municipalidadActual, RelojDeBaseDeDatos $reloj): int
    {
        $argumento = $this->argument('email');
        $email = is_string($argumento) ? Str::lower(trim($argumento)) : '';

        $validador = Validator::make(['email' => $email], ['email' => ['required', 'email:rfc', 'max:255']]);

        if ($validador->fails()) {
            $this->error('El correo no es válido.');

            return self::FAILURE;
        }

        $resultado = $municipalidadActual->sinAislamiento(function () use ($email, $reloj): ?string {
            if (User::query()->where('email', $email)->exists()) {
                return null;
            }

            $usuario = new User([
                'name' => Rol::SuperAdmin->etiqueta(),
                'email' => $email,
                'password' => Str::random(64),
            ]);
            $usuario->forceFill([
                'rol' => Rol::SuperAdmin,
                'tenant_id' => null,
                'email_verified_at' => $reloj->ahora(),
            ])->save();

            return Password::broker(config('fortify.passwords'))->sendResetLink(['email' => $email]);
        });

        if ($resultado === null) {
            $this->error('Ya existe una cuenta con ese correo.');

            return self::FAILURE;
        }

        if ($resultado !== Password::RESET_LINK_SENT) {
            $this->warn("Se creó la cuenta, pero no se pudo enviar el enlace de contraseña ({$resultado}). Se puede generar desde «Olvidé mi contraseña».");

            return self::FAILURE;
        }

        $this->info("Súper Admin {$email} creado. Se envió el enlace para definir su contraseña.");

        return self::SUCCESS;
    }
}
