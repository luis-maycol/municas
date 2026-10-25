<?php

namespace App\Actions\Postulantes;

use App\Models\CambioCorreo;
use App\Models\User;
use App\Notifications\VerificarCorreoNuevo;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Pide cambiar el correo de la cuenta: `users.email` no cambia hasta confirmar con el token
 * que llega al correo nuevo (FR-010b). Un pedido nuevo anula los pendientes anteriores.
 */
class SolicitarCambioCorreo
{
    public const MINUTOS_DE_VIGENCIA = 60;

    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    public function ejecutar(User $cuenta, string $emailNuevo): CambioCorreo
    {
        $token = Str::random(64);

        $cambio = DB::transaction(function () use ($cuenta, $emailNuevo, $token): CambioCorreo {
            CambioCorreo::query()->where('user_id', $cuenta->id)->whereNull('confirmado_en')->delete();

            $cambio = new CambioCorreo([
                'email_nuevo' => $emailNuevo,
                'token_hash' => hash('sha256', $token),
                'vence_en' => $this->reloj->ahora()->addMinutes(self::MINUTOS_DE_VIGENCIA),
            ]);
            $cambio->setAttribute('user_id', $cuenta->id);
            $cambio->save();

            return $cambio;
        });

        Notification::route('mail', $emailNuevo)->notify(new VerificarCorreoNuevo($token, self::MINUTOS_DE_VIGENCIA));

        return $cambio;
    }
}
