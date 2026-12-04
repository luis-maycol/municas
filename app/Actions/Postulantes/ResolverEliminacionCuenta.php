<?php

namespace App\Actions\Postulantes;

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Enums\EstadoSolicitud;
use App\Jobs\BorrarArchivos;
use App\Models\CambioCorreo;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\Sustento;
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
 * después del commit al correo guardado antes de vaciarlo.
 *
 * No se aprueba mientras tenga una postulación enviada en una convocatoria abierta; rechazar sí
 * se puede (FR-039, R-98).
 *
 * De sus postulaciones (FR-039, R-98) borra las nunca enviadas y los cambios sin enviar. Las
 * enviadas quedan bloqueadas tal como están hasta que `municas:suprimir-postulaciones` las
 * suprima al cumplir el plazo de retención, pendiente de validar con asesoría legal.
 *
 * Corre en el contexto global del Súper Admin (`contexto.global`): las postulaciones son de
 * varias municipalidades y cada escritura sale de una fila ya leída.
 */
class ResolverEliminacionCuenta
{
    public const NOMBRE_ANONIMIZADO = 'Cuenta anonimizada';

    public const string MOTIVO_DE_BLOQUEO = 'No se puede aprobar: tiene postulaciones enviadas en convocatorias abiertas. Podrá aprobarse cuando las retire o cuando cierren.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly PostulacionesAbiertasDelPostulante $postulacionesAbiertas,
    ) {}

    /**
     * @throws ValidationException si la solicitud ya fue resuelta o no se puede aprobar todavía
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

            if ($aprobada) {
                $this->exigirSinPostulacionesAbiertas($postulante);
            }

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

        $this->borrarLoNoEnviado($postulante);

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

    /**
     * Primero bloquea sus postulaciones, para que un envío o un retiro en curso termine antes de
     * decidir. Estas lecturas con candado van antes de la primera lectura consistente de la
     * transacción, así que la consulta siguiente ya ve lo que confirmaron.
     *
     * @throws ValidationException en `estado`
     */
    private function exigirSinPostulacionesAbiertas(Postulante $postulante): void
    {
        Postulacion::query()->useWritePdo()->delPostulante($postulante)->orderBy('id')->lockForUpdate()->get(['id']);

        if ($this->postulacionesAbiertas->existe($postulante)) {
            throw ValidationException::withMessages(['estado' => self::MOTIVO_DE_BLOQUEO]);
        }
    }

    /**
     * Bloquea cada postulación (como el envío, nunca la convocatoria), así que un envío que
     * estuviera confirmando se resuelve antes y su versión se conserva. Los sustentos que ninguna
     * versión usa se eliminan; sus archivos, en cola después del commit.
     */
    private function borrarLoNoEnviado(Postulante $postulante): void
    {
        $postulaciones = Postulacion::query()->useWritePdo()->delPostulante($postulante)->orderBy('id')->lockForUpdate()->get();

        foreach ($postulaciones as $postulacion) {
            $sinEnviar = Sustento::query()
                ->useWritePdo()
                ->where('tenant_id', $postulacion->tenant_id)
                ->where('postulacion_id', $postulacion->id)
                ->whereDoesntHave('versiones')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $claves = array_values($sinEnviar->whereNull('borrado_en')->map(fn (Sustento $sustento): string => $sustento->clave)->all());

            Sustento::query()
                ->where('tenant_id', $postulacion->tenant_id)
                ->whereIn('id', $sinEnviar->modelKeys())
                ->delete();

            $fila = Postulacion::query()
                ->where('tenant_id', $postulacion->tenant_id)
                ->whereKey($postulacion->id);

            if ($postulacion->ultima_version === 0) {
                $fila->delete();
            } else {
                $fila->update(['borrador' => json_encode(['respuestas' => (object) [], 'bonificaciones' => [], 'declaraciones' => []])]);
            }

            if ($claves !== []) {
                BorrarArchivos::dispatch($postulacion->tenant_id, $claves);
            }
        }
    }
}
