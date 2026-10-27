<?php

namespace App\Actions\Invitaciones;

use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Notifications\InvitacionRecibida;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Emite una invitación de un solo uso para el personal de una municipalidad (FR-006, R-04).
 * El token en claro solo viaja en el correo; en la BD queda su SHA-256. El vencimiento sale
 * de la hora de MySQL (Principio II). La validación de correo libre la hace el FormRequest.
 */
class EmitirInvitacion
{
    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
    ) {}

    /**
     * `tenant_id` se asigna explícitamente: el Súper Admin emite desde un contexto global.
     */
    public function ejecutar(Municipalidad $municipalidad, string $email, string $nombre, Rol $rol): Invitacion
    {
        if (! $rol->esPersonal()) {
            throw new InvalidArgumentException('Solo se invita al personal de una municipalidad (RRHH o evaluador).');
        }

        $token = Str::random(64);
        $diasDeVigencia = config()->integer('municas.invitacion_dias');

        $invitacion = new Invitacion([
            'email' => Str::lower(trim($email)),
            'nombre' => $nombre,
            'rol' => $rol,
            'token_hash' => hash('sha256', $token),
            'estado' => EstadoInvitacion::Pendiente,
            'vence_en' => $this->reloj->ahora()->addDays($diasDeVigencia),
            'invitado_por' => auth()->id(),
        ]);
        $invitacion->setAttribute('tenant_id', $municipalidad->id);
        $invitacion->save();

        $this->auditor->registrar('invitacion.emitida', $invitacion, [
            'email' => $invitacion->email,
            'rol' => $rol->value,
        ], $municipalidad->id);

        Notification::route('mail', $invitacion->email)->notify(new InvitacionRecibida(
            $municipalidad->id,
            $token,
            $municipalidad->razon_social,
            $rol,
            $diasDeVigencia,
        ));

        return $invitacion;
    }
}
