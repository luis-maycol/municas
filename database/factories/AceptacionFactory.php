<?php

namespace Database\Factories;

use App\Enums\ClaveTextoLegal;
use App\Enums\TipoAceptacion;
use App\Models\Aceptacion;
use App\Models\Municipalidad;
use App\Models\TextoLegal;
use App\Models\VersionPostulacion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Aceptaciones con BelongsToTenant: por defecto crea una versión enviada en la misma
 * municipalidad y acepta la declaración de veracidad vigente que cargó la migración de textos
 * legales; `de($version)` y `texto($clave)` usan otros. La hora es la del envío de la versión.
 * Hay que llamarla dentro de un contexto (lee la versión).
 *
 * @extends Factory<Aceptacion>
 */
class AceptacionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'version_postulacion_id' => fn (array $atributos): int => VersionPostulacion::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'postulante_id' => fn (array $atributos): int => $this->version($atributos)->postulacion->postulante_id,
            'tipo' => TipoAceptacion::DeclaracionLey,
            'texto_legal_id' => fn (): int => $this->textoVigente(ClaveTextoLegal::DjVeracidad)->id,
            'documento_convocatoria_id' => null,
            'sha256_contenido' => fn (array $atributos): string => $this->huellaRellenada(
                TextoLegal::query()->findOrFail($atributos['texto_legal_id']),
                Municipalidad::query()->findOrFail($atributos['tenant_id']),
            ),
            'aceptada_en' => fn (array $atributos): mixed => $this->version($atributos)->enviada_en,
            'ip' => '203.0.113.10',
        ];
    }

    public function de(VersionPostulacion $version): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $version->tenant_id,
            'version_postulacion_id' => $version->id,
        ]);
    }

    /**
     * Acepta el texto vigente de esa clave; el consentimiento se registra con su propio tipo.
     */
    public function texto(ClaveTextoLegal $clave): static
    {
        return $this->state(fn (): array => [
            'tipo' => $clave === ClaveTextoLegal::ConsentimientoDatos ? TipoAceptacion::ConsentimientoDatos : TipoAceptacion::DeclaracionLey,
            'texto_legal_id' => $this->textoVigente($clave)->id,
        ]);
    }

    /**
     * Lo aceptado es el texto con la razón social en lugar de `{municipalidad}` (R-89).
     */
    private function huellaRellenada(TextoLegal $texto, Municipalidad $municipalidad): string
    {
        return hash('sha256', str_replace('{municipalidad}', $municipalidad->razon_social, $texto->contenido));
    }

    private function textoVigente(ClaveTextoLegal $clave): TextoLegal
    {
        return TextoLegal::query()->where('clave', $clave)->orderByDesc('vigente_desde')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function version(array $atributos): VersionPostulacion
    {
        return VersionPostulacion::query()->with('postulacion')->findOrFail($atributos['version_postulacion_id']);
    }
}
