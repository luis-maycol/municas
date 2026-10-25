<?php

namespace App\Actions\Postulantes;

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Enums\EstadoSolicitud;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Solicitud de corrección de DNI, nombres o fecha de nacimiento, que revisa el Súper Admin
 * (FR-010a). Se rechaza mientras el postulante tenga una postulación enviada en una
 * convocatoria abierta (FR-010c, R-09).
 */
class SolicitarCorreccionIdentidad
{
    public const DIAS_HABILES_DE_REVISION = 5;

    public const ZONA_HORARIA_DE_PLAZOS = 'America/Lima';

    public function __construct(
        private readonly PostulacionesAbiertasDelPostulante $postulacionesAbiertas,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @param  'dni'|'nombres'|'fecha_nacimiento'  $campo
     *
     * @throws ValidationException si tiene una postulación abierta
     */
    public function ejecutar(Postulante $postulante, string $campo, string $valorSolicitado, string $motivo): SolicitudCorreccionIdentidad
    {
        if ($this->postulacionesAbiertas->existe($postulante)) {
            throw ValidationException::withMessages(['campo' => self::motivoPorPostulacionAbierta()]);
        }

        $solicitud = new SolicitudCorreccionIdentidad([
            'campo' => $campo,
            'valor_actual' => self::valorActual($postulante, $campo),
            'valor_solicitado' => $valorSolicitado,
            'motivo' => $motivo,
            'estado' => EstadoSolicitud::Pendiente,
            'revision_vence_en' => $this->venceEn($this->reloj->ahora()),
        ]);
        $postulante->solicitudesCorreccion()->save($solicitud);

        return $solicitud;
    }

    public static function motivoPorPostulacionAbierta(): string
    {
        return 'No puedes corregir tu DNI, nombres ni fecha de nacimiento mientras tengas una postulación enviada en una convocatoria abierta. Podrás pedirlo cuando la convocatoria cierre.';
    }

    public static function valorActual(Postulante $postulante, string $campo): ?string
    {
        return match ($campo) {
            'dni' => $postulante->dni,
            'nombres' => $postulante->nombres,
            'fecha_nacimiento' => $postulante->fecha_nacimiento->toDateString(),
            default => null,
        };
    }

    /**
     * 5 días hábiles, de lunes a viernes y sin descontar feriados, contados en hora de Lima
     * desde la hora de la BD; se guarda en UTC.
     */
    private function venceEn(CarbonImmutable $ahora): CarbonImmutable
    {
        $plazo = $ahora->setTimezone(self::ZONA_HORARIA_DE_PLAZOS);
        $dias = 0;

        while ($dias < self::DIAS_HABILES_DE_REVISION) {
            $plazo = $plazo->addDay();

            if ($plazo->isWeekday()) {
                $dias++;
            }
        }

        return $plazo->utc();
    }
}
