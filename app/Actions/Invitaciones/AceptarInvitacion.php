<?php

namespace App\Actions\Invitaciones;

use App\Enums\EstadoInvitacion;
use App\Exceptions\InvitacionRechazadaException;
use App\Models\Invitacion;
use App\Models\User;
use App\Services\Auditor;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;
use Throwable;

/**
 * Consume una invitación una sola vez y crea la cuenta del personal (FR-007, SC-004, R-04).
 *
 * El consumo es un UPDATE condicional en la BD (excepción justificada en plan.md, Complexity
 * Tracking): ante dos clics simultáneos solo uno afecta la fila. El vencimiento se decide con
 * `CURRENT_TIMESTAMP(6)` dentro de la misma sentencia, nunca con la hora de PHP. Nunca se
 * hace `lockForUpdate()`.
 */
class AceptarInvitacion
{
    public function __construct(
        private readonly MunicipalidadActual $municipalidadActual,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
    ) {}

    /**
     * Deja establecida la municipalidad de la invitación para el resto de la petición.
     *
     * @throws InvitacionRechazadaException
     */
    public function ejecutar(#[SensitiveParameter] string $token, #[SensitiveParameter] string $password): User
    {
        $tokenHash = hash('sha256', $token);

        $invitacion = $this->municipalidadActual->sinAislamiento(
            fn (): ?Invitacion => Invitacion::query()->with('municipalidad')->where('token_hash', $tokenHash)->first(),
        );

        if ($invitacion === null) {
            throw InvitacionRechazadaException::invalida();
        }

        try {
            return DB::transaction(fn (): User => $this->consumir($invitacion, $tokenHash, $password));
        } catch (UniqueConstraintViolationException $excepcion) {
            $this->municipalidadActual->limpiar();

            throw InvitacionRechazadaException::correoConCuenta($excepcion);
        } catch (Throwable $excepcion) {
            $this->municipalidadActual->limpiar();

            throw $excepcion;
        }
    }

    private function consumir(Invitacion $invitacion, string $tokenHash, #[SensitiveParameter] string $password): User
    {
        $consumidas = DB::update(
            'UPDATE invitaciones SET estado = ?, usada_en = CURRENT_TIMESTAMP(6), updated_at = CURRENT_TIMESTAMP(6) '
            .'WHERE token_hash = ? AND tenant_id = ? AND estado = ? AND vence_en > CURRENT_TIMESTAMP(6)',
            [EstadoInvitacion::Usada->value, $tokenHash, $invitacion->tenant_id, EstadoInvitacion::Pendiente->value],
        );

        if ($consumidas !== 1) {
            throw InvitacionRechazadaException::invalida();
        }

        $this->municipalidadActual->establecer($invitacion->municipalidad);

        $usuario = new User([
            'name' => $invitacion->nombre,
            'email' => $invitacion->email,
            'password' => $password,
        ]);
        $usuario->forceFill([
            'rol' => $invitacion->rol,
            'tenant_id' => $invitacion->tenant_id,
            'email_verified_at' => $this->reloj->ahora(),
        ])->save();

        $this->auditor->registrar('invitacion.usada', $invitacion, ['usuario_id' => $usuario->id], actor: $usuario);

        return $usuario;
    }
}
