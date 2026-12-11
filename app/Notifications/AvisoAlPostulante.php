<?php

namespace App\Notifications;

use App\Enums\TipoAviso;
use App\Jobs\Concerns\ConTenant;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Services\RegistroDeAvisos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base de los cuatro avisos por correo al postulante (FR-001 a FR-013, R-118, R-119): se encolan
 * después del commit en la cola por defecto (una falla de envío se reintenta sin tocar la acción
 * de negocio), llevan solo IDs y leen lo demás al enviarse, dentro del contexto de su
 * municipalidad (ConTenant). `shouldSend()` reclama la fila de `avisos_enviados` antes de enviar,
 * así que cada aviso sale una sola vez por postulación y hecho.
 *
 * Trato neutro y minimización (R-121): municipalidad, convocatoria y el dato del hito; nunca
 * puntajes, orden de mérito, condición, DNI, nombres, observaciones, textos de reclamo o
 * respuesta ni archivos.
 */
abstract class AvisoAlPostulante extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    /**
     * `postulacionId` no es `readonly`: al deserializar el job, la cola lo asigna desde la clase
     * concreta, y PHP solo deja inicializar un `readonly` desde la clase que lo declara.
     */
    public function __construct(int $tenantId, public int $postulacionId)
    {
        $this->tenantId = $tenantId;
    }

    /**
     * El hito del aviso.
     */
    abstract public function tipo(): TipoAviso;

    /**
     * ID del hecho que avisa: la postulación, la publicación, el reclamo o la convocatoria.
     */
    abstract public function referencia(): int;

    /**
     * Pie de los cuatro avisos (R-130): va después del botón, como última línea del correo.
     */
    public const string PIE = 'Mensaje automático de MuniCAS. No se reciben respuestas en esta dirección.';

    /**
     * Asunto, saludo, líneas y botón propios del aviso; el pie lo agrega `toMail()`.
     */
    abstract protected function mensaje(): MailMessage;

    final public function toMail(object $notifiable): MailMessage
    {
        return $this->mensaje()->line(self::PIE);
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Espera creciente entre intentos (segundos); los intentos los fija el trabajador.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * Reclama el envío con el UUID de esta notificación (R-119): un duplicado no se envía y un
     * reintento del mismo job tras una falla sí.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->ejecutarEnSuContexto(fn (): bool => app(RegistroDeAvisos::class)->reclamar(
            (int) $this->tenantId,
            $this->postulacionId,
            $this->tipo(),
            $this->referencia(),
            (string) $this->id,
        ));
    }

    /**
     * La postulación del aviso con su convocatoria y su municipalidad, leídas del Primary en el
     * contexto de la municipalidad del aviso.
     */
    protected function postulacion(): Postulacion
    {
        return $this->ejecutarEnSuContexto(fn (): Postulacion => Postulacion::query()
            ->useWritePdo()
            ->with(['convocatoria', 'municipalidad', 'puestoVigente', 'puesto'])
            ->findOrFail($this->postulacionId));
    }

    /**
     * Correo con el asunto «<hito> · <código>» y el saludo común.
     */
    protected function correo(Convocatoria $convocatoria): MailMessage
    {
        return (new MailMessage)
            ->subject($this->tipo()->etiqueta().' · '.$convocatoria->codigo)
            ->greeting('Hola:');
    }

    /**
     * «la convocatoria CAS N.° 001-2026 de la Municipalidad …»: el pie común de cada aviso.
     */
    protected function deLaConvocatoria(Convocatoria $convocatoria, Municipalidad $municipalidad): string
    {
        return "la convocatoria {$convocatoria->codigo} de la {$municipalidad->razon_social}";
    }
}
