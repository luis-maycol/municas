<?php

namespace App\Services;

use App\Enums\ClaveTextoLegal;
use App\Enums\TipoAceptacion;

/**
 * Una declaración que el envío exige aceptar (FR-019, FR-020, R-89): un texto legal vigente
 * (declaración de ley o consentimiento, con su clave y versión) o un formato verificado de la
 * convocatoria, con la huella de su contenido: la del texto ya rellenado o la del PDF.
 */
final readonly class DeclaracionRequerida
{
    public function __construct(
        public TipoAceptacion $tipo,
        public int $referencia,
        public string $sha256,
        public string $titulo,
        public ?ClaveTextoLegal $clave = null,
        public ?string $version = null,
    ) {}

    public static function deTexto(TextoLegalRellenado $texto): self
    {
        return new self(
            tipo: self::tipoDe($texto->clave),
            referencia: $texto->id,
            sha256: $texto->sha256,
            titulo: $texto->titulo,
            clave: $texto->clave,
            version: $texto->version,
        );
    }

    /**
     * El consentimiento se registra con su propio tipo; las demás claves son declaraciones de ley.
     */
    public static function tipoDe(ClaveTextoLegal $clave): TipoAceptacion
    {
        return $clave === ClaveTextoLegal::ConsentimientoDatos ? TipoAceptacion::ConsentimientoDatos : TipoAceptacion::DeclaracionLey;
    }

    public function esFormato(): bool
    {
        return $this->tipo === TipoAceptacion::FormatoConvocatoria;
    }

    /**
     * Misma declaración (tipo y referencia), sin mirar la huella.
     */
    public function mismaQue(AceptacionDeclarada $aceptada): bool
    {
        return $this->tipo === $aceptada->tipo && $this->referencia === $aceptada->referencia;
    }

    /**
     * Mensaje de lo que falta, el mismo que muestra «Revisión».
     */
    public function faltante(): string
    {
        return "Lee y acepta «{$this->titulo}».";
    }

    /**
     * Entrada de `contenido.aceptaciones` (data-model.md, R-86): solo enteros y cadenas.
     *
     * @return array<string, int|string>
     */
    public function enContenido(): array
    {
        return $this->esFormato()
            ? ['tipo' => $this->tipo->value, 'documento' => $this->referencia, 'sha256' => $this->sha256]
            : ['tipo' => $this->tipo->value, 'clave' => (string) $this->clave?->value, 'version' => (string) $this->version, 'sha256' => $this->sha256];
    }
}
