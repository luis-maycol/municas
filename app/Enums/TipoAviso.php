<?php

namespace App\Enums;

/**
 * Hito de la postulación que genera un aviso por correo (FR-010, FR-011, R-119). Con la referencia
 * del hecho (la postulación, la publicación, el reclamo o la convocatoria) identifica el aviso en
 * `avisos_enviados`, que lo deja enviar una sola vez por postulación.
 */
enum TipoAviso: string
{
    case PostulacionRecibida = 'postulacion_recibida';
    case ResultadosPublicados = 'resultados_publicados';
    case ReclamoResuelto = 'reclamo_resuelto';
    case ConvocatoriaConcluida = 'convocatoria_concluida';

    /**
     * El hito como va en el asunto del correo: «<etiqueta> · <código de la convocatoria>».
     */
    public function etiqueta(): string
    {
        return match ($this) {
            self::PostulacionRecibida => 'Postulación recibida',
            self::ResultadosPublicados => 'Resultados publicados',
            self::ReclamoResuelto => 'Reclamo resuelto',
            self::ConvocatoriaConcluida => 'Convocatoria concluida',
        };
    }
}
