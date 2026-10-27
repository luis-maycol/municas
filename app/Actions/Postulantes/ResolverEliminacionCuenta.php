<?php

namespace App\Actions\Postulantes;

use App\Enums\EstadoSolicitud;
use App\Models\CambioCorreo;
use App\Models\Postulante;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\User;
use App\Notifications\EliminacionCuentaResuelta;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Resuelve una solicitud de eliminación de cuenta (FR-019, R-18). Aprobar **anonimiza** en
 * una sola transacción, sin borrar filas referenciadas ni usar `nullOnDelete`: vacía los
 * datos personales, bloquea el acceso, borra formación, experiencia y cambios de correo y
 * suprime los datos de sus correcciones; conserva auditorías y solicitudes. El aviso va
 * después del commit al correo guardado antes de vaciarlo. El alcance de la supresión y los
 * plazos de retención quedan por validar con asesoría legal.
 */
class ResolverEliminacionCuenta
{
    public const NOMBRE_ANONIMIZADO = 'Cuenta anonimizada';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException si la solicitud ya fue resuelta
     */
    public function ejecutar(SolicitudEliminacionCuenta $solicitud, EstadoSolicitud $estado, ?string $observacion, User $revisor): void
    {
        $aprobada = $estado === EstadoSolicitud::Aprobada;

        $destino = DB::transaction(function () use ($solicitud, $estado, $observacion, $revisor, $aprobada): ?string {
            $solicitud = SolicitudEliminacionCuenta::query()->lockForUpdate()->findOrFail($solicitud->id);

            if ($solicitud->estado !== EstadoSolicitud::Pendiente) {
                throw ValidationException::withMessages(['estado' => 'La solicitud ya fue resuelta.']);
            }

            $postulante = Postulante::query()->lockForUpdate()->findOrFail($solicitud->postulante_id);
            $correo = $postulante->user->email;
            $ahora = $this->reloj->ahora();

            if ($aprobada) {
                $this->anonimizar($postulante, $ahora->format('Y-m-d H:i:s.u'));
            }

            $solicitud->forceFill([
                'estado' => $estado,
                'observacion' => $observacion,
                'revisada_por' => $revisor->id,
                'revisada_en' => $ahora,
            ])->save();

            $this->auditor->registrar($aprobada ? 'cuenta.eliminacion_aprobada' : 'cuenta.eliminacion_rechazada', $solicitud, actor: $revisor);

            return $correo;
        });

        if ($destino !== null) {
            Notification::route('mail', $destino)->notify(new EliminacionCuentaResuelta($aprobada, $observacion));
        }
    }

    private function anonimizar(Postulante $postulante, string $ahora): void
    {
        $cuenta = $postulante->user;

        $cuenta->forceFill([
            'email' => null,
            'name' => self::NOMBRE_ANONIMIZADO,
            'password' => Str::random(64),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'remember_token' => Str::random(60),
            'anonimizado_en' => $ahora,
            'sesiones_invalidadas_en' => $ahora,
        ])->save();
        $cuenta->passkeys()->delete();

        $postulante->forceFill([
            'dni' => null,
            'nombres' => null,
            'celular' => null,
            'anonimizado_en' => $ahora,
        ])->save();

        $postulante->formaciones()->delete();
        $postulante->experiencias()->delete();
        CambioCorreo::query()->where('user_id', $cuenta->id)->delete();

        $postulante->solicitudesCorreccion()->update([
            'valor_actual' => null,
            'valor_solicitado' => null,
            'motivo' => null,
            'datos_suprimidos_en' => $ahora,
        ]);
    }
}
