<?php

namespace App\Services;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\VersionPostulacion;
use Carbon\CarbonImmutable;

/**
 * Resultado de `ConfirmarPostulacion` (contracts/servicios-y-trabajos.md, R-84): el tipo, la
 * versión (si la hay) y el mensaje para el postulante. La decisión del plazo ya la tomó la
 * sentencia del envío; `porDisponibilidad()` solo redacta el motivo de un rechazo, con la hora
 * de la BD leída después, y también lo usan el inicio de la postulación y el asistente para
 * explicar por qué no se puede postular (FR-003, FR-004).
 */
final readonly class ResultadoDelEnvio
{
    public const string ACEPTADO = 'aceptado';

    public const string REPETIDO = 'repetido';

    public const string FUERA_DE_PLAZO = 'fuera_de_plazo';

    public const string MUNICIPALIDAD_INACTIVA = 'municipalidad_inactiva';

    public const string CONVOCATORIA_NO_DISPONIBLE = 'convocatoria_no_disponible';

    public const string REVISION_CAMBIADA = 'revision_cambiada';

    public const string OTRA_VERSION = 'otra_version';

    private const string ZONA = 'America/Lima';

    /**
     * @param  self::*  $tipo
     */
    public function __construct(
        public string $tipo,
        public string $mensaje,
        public ?VersionPostulacion $version = null,
    ) {}

    public static function aceptado(VersionPostulacion $version, string $codigoVisible): self
    {
        return new self(self::ACEPTADO, "Recibimos tu postulación. Tu código es {$codigoVisible}.", $version);
    }

    /**
     * El mismo envío llegó otra vez (doble clic, reintento): se devuelve la versión ya registrada,
     * sin evaluar el plazo (FR-007).
     */
    public static function repetido(VersionPostulacion $version, bool $retirada): self
    {
        return new self(self::REPETIDO, $retirada
            ? 'Este envío ya estaba registrado, pero después retiraste tu postulación.'
            : 'Este envío ya estaba registrado. Esta es tu constancia.', $version);
    }

    public static function revisionCambiada(): self
    {
        return new self(self::REVISION_CAMBIADA, 'Tu postulación cambió en otra ventana; revísala y envíala de nuevo.');
    }

    public static function otraVersion(): self
    {
        return new self(self::OTRA_VERSION, 'Se envió otra versión desde otra ventana; revisa tu postulación.');
    }

    /**
     * Por qué la convocatoria no recibe postulaciones a esa hora, o nulo si las recibe. Solo
     * redacta el mensaje: nunca decide un envío (R-64, R-84).
     */
    public static function porDisponibilidad(Convocatoria $convocatoria, Municipalidad $municipalidad, CarbonImmutable $ahora): ?self
    {
        $inicio = $convocatoria->postulacion_inicio_en;
        $cierre = $convocatoria->postulacion_cierre_en;

        return match (true) {
            $municipalidad->estaSuspendida() => new self(self::MUNICIPALIDAD_INACTIVA, 'La municipalidad está suspendida y no recibe postulaciones por ahora.'),
            ! $municipalidad->aceptaPostulaciones() => new self(self::MUNICIPALIDAD_INACTIVA, 'La municipalidad fue dada de baja y ya no recibe postulaciones.'),
            $convocatoria->estado === EstadoConvocatoria::Cancelada => new self(self::CONVOCATORIA_NO_DISPONIBLE, 'La convocatoria fue cancelada y ya no recibe postulaciones.'),
            $inicio === null || $cierre === null,
            ! in_array($convocatoria->estado, [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion, EstadoConvocatoria::Cerrada], true) => new self(self::CONVOCATORIA_NO_DISPONIBLE, 'La convocatoria ya no recibe postulaciones.'),
            $ahora->lessThan($inicio) => new self(self::CONVOCATORIA_NO_DISPONIBLE, 'La postulación abre el '.$inicio->setTimezone(self::ZONA)->format('d/m/Y \a \l\a\s H:i').'.'),
            $ahora->greaterThanOrEqualTo($cierre) || $convocatoria->estado === EstadoConvocatoria::Cerrada => self::fueraDePlazo($cierre),
            default => null,
        };
    }

    /**
     * «La postulación cerró a las 23:59:59 del 15/12/2026.»: el último minuto admitido, el anterior
     * al fin guardado, en hora de Lima (FR-003, R-63).
     */
    public static function fueraDePlazo(CarbonImmutable $cierre): self
    {
        $ultimoMinuto = $cierre->setTimezone(self::ZONA)->subMinute();

        return new self(self::FUERA_DE_PLAZO, 'La postulación cerró a las '.$ultimoMinuto->format('H:i').':59 del '.$ultimoMinuto->format('d/m/Y').'.');
    }

    /**
     * Un envío sin una causa visible al releer (p. ej. una prórroga que llegó justo después).
     */
    public static function noRegistrado(): self
    {
        return new self(self::CONVOCATORIA_NO_DISPONIBLE, 'No pudimos registrar tu envío. Inténtalo de nuevo.');
    }

    public function exitoso(): bool
    {
        return in_array($this->tipo, [self::ACEPTADO, self::REPETIDO], true);
    }

    /**
     * Campo del error 422 del contrato: `revision` si el borrador cambió; si no, `plazo`.
     */
    public function campo(): string
    {
        return in_array($this->tipo, [self::REVISION_CAMBIADA, self::OTRA_VERSION], true) ? 'revision' : 'plazo';
    }
}
