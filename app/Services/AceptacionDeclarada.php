<?php

namespace App\Services;

use App\Enums\TipoAceptacion;

/**
 * Lo que el navegador dice que el postulante aceptó (R-89): el tipo, la referencia (el texto
 * legal o el formato de la convocatoria) y la huella del contenido que se le mostró. Solo se
 * cree después de compararla con lo vigente (`CompletitudDelEnvio::aceptaciones()`).
 */
final readonly class AceptacionDeclarada
{
    public function __construct(
        public TipoAceptacion $tipo,
        public int $referencia,
        public string $sha256,
    ) {}

    /**
     * Desde los campos ya validados de una petición (`tipo`, `referencia`, `sha256`).
     *
     * @param  array{tipo: string, referencia: int|string, sha256: string}  $campos
     */
    public static function desde(array $campos): self
    {
        return new self(TipoAceptacion::from($campos['tipo']), (int) $campos['referencia'], strtolower($campos['sha256']));
    }

    /**
     * Forma en que se guarda marcada en el borrador (data-model.md).
     *
     * @return array{tipo: string, referencia: int, sha256: string}
     */
    public function enBorrador(): array
    {
        return ['tipo' => $this->tipo->value, 'referencia' => $this->referencia, 'sha256' => $this->sha256];
    }
}
