<?php

namespace App\Services;

use App\Enums\TipoAviso;
use App\Models\AvisoEnviado;

/**
 * Exactamente un aviso por postulación y hecho (FR-010, FR-011, R-119). Antes de enviar, la
 * notificación reclama la fila de `avisos_enviados` con su UUID (`insertOrIgnore`: el `UNIQUE
 * (postulacion_id, tipo, referencia)` de MySQL decide, no PHP); al confirmarse el envío
 * (`NotificationSent`) la fila se marca con la hora de la BD. Un duplicado (la misma acción
 * despachada dos veces, un reparto reintentado) trae otro UUID y no reclama; un reintento del
 * mismo job tras una falla de envío trae el mismo UUID y vuelve a intentar hasta marcarse.
 *
 * Hueco aceptado (R-119): si el servidor de correo acepta el mensaje y el proceso muere antes de
 * `NotificationSent`, el reintento de ese mismo job lo reenvía. Frente a duplicados y reintentos
 * de la cola la garantía se cumple; frente a la caída del proceso en ese instante, no.
 */
class RegistroDeAvisos
{
    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    /**
     * Reclama el envío para esa notificación: `true` si la fila es de su UUID y aún no se envió.
     * Corre en el contexto de la municipalidad del aviso; `tenant_id` va explícito porque el
     * `insertOrIgnore` no pasa por los eventos del modelo.
     */
    public function reclamar(int $tenantId, int $postulacionId, TipoAviso $tipo, int $referencia, string $notificacionId): bool
    {
        AvisoEnviado::query()->insertOrIgnore([
            'tenant_id' => $tenantId,
            'postulacion_id' => $postulacionId,
            'tipo' => $tipo->value,
            'referencia' => $referencia,
            'notificacion_id' => $notificacionId,
            'enviado_en' => null,
            'created_at' => $this->reloj->expresionAhora(),
        ]);

        $fila = AvisoEnviado::query()
            ->useWritePdo()
            ->where('postulacion_id', $postulacionId)
            ->where('tipo', $tipo)
            ->where('referencia', $referencia)
            ->first(['id', 'notificacion_id', 'enviado_en']);

        return $fila !== null && $fila->notificacion_id === $notificacionId && $fila->enviado_en === null;
    }

    /**
     * Marca como enviada la fila que reclamó esa notificación, con la hora de la BD.
     */
    public function marcarEnviado(string $notificacionId): void
    {
        AvisoEnviado::query()
            ->where('notificacion_id', $notificacionId)
            ->whereNull('enviado_en')
            ->update(['enviado_en' => $this->reloj->expresionAhora()]);
    }
}
