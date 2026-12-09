<?php

namespace App\Services;

use App\Models\Reclamo;

/**
 * Resultado de `RegistrarReclamo` (contracts/servicios-y-trabajos.md, R-108): el tipo, el reclamo
 * (si lo hay) y el mensaje para el postulante. La decisión del plazo ya la tomó la sentencia del
 * `INSERT ... SELECT`; los constructores de rechazo solo redactan el motivo, con la hora de Lima.
 */
final readonly class ResultadoDelReclamo
{
    public const string ACEPTADO = 'aceptado';

    public const string REPETIDO = 'repetido';

    public const string FUERA_DE_PLAZO = 'fuera_de_plazo';

    public const string SIN_DERECHO = 'sin_derecho';

    public const string PUBLICACION_NO_VIGENTE = 'publicacion_no_vigente';

    /**
     * @param  self::*  $tipo
     */
    public function __construct(
        public string $tipo,
        public string $mensaje,
        public ?Reclamo $reclamo = null,
    ) {}

    public static function aceptado(Reclamo $reclamo): self
    {
        return new self(self::ACEPTADO, 'Recibimos tu '.$reclamo->numeroVisible().'.', $reclamo);
    }

    /**
     * El mismo reclamo llegó otra vez (doble clic, reintento): se devuelve el ya presentado.
     */
    public static function repetido(Reclamo $reclamo): self
    {
        return new self(self::REPETIDO, 'Ya habías presentado este reclamo: '.$reclamo->numeroVisible().'.', $reclamo);
    }

    public static function fueraDePlazo(string $mensaje): self
    {
        return new self(self::FUERA_DE_PLAZO, $mensaje);
    }

    public static function sinDerecho(): self
    {
        return new self(self::SIN_DERECHO, 'Tu resultado de esta etapa no admite reclamos.');
    }

    public static function publicacionNoVigente(): self
    {
        return new self(self::PUBLICACION_NO_VIGENTE, 'Estos resultados ya fueron reemplazados por una publicación nueva: reclama sobre la vigente.');
    }

    public function fueAceptado(): bool
    {
        return $this->tipo === self::ACEPTADO || $this->tipo === self::REPETIDO;
    }
}
