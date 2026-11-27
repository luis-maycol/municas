<?php

namespace Database\Factories;

use App\Enums\EstadoDocumento;
use App\Enums\Rol;
use App\Enums\TipoDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Documentos con BelongsToTenant: la convocatoria y quien sube se crean en la misma
 * municipalidad; `de($convocatoria)` usa una existente. La clave sigue la Regla 4. Por defecto
 * es `pendiente` (sin huella); `verificado()` le pone tamaño, SHA-256 y fecha de verificación.
 * La factory no escribe el objeto en el disco: la prueba lo pone si lo necesita.
 *
 * @extends Factory<DocumentoConvocatoria>
 */
class DocumentoConvocatoriaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'tipo' => TipoDocumento::Bases,
            'nombre' => 'Bases de la convocatoria',
            'clave' => fn (array $atributos): string => "tenants/{$atributos['tenant_id']}/convocatorias/{$atributos['convocatoria_id']}/".Str::uuid().'.pdf',
            'estado' => EstadoDocumento::Pendiente,
            'subido_por' => fn (array $atributos): int => User::factory()->create(['rol' => Rol::Rrhh, 'tenant_id' => $atributos['tenant_id']])->id,
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }

    /**
     * Verificado con la huella del PDF mínimo de las pruebas (`contenidoDePdf()`).
     */
    public function verificado(): static
    {
        return $this->state(function (): array {
            $contenido = "%PDF-1.7\n% Bases de la convocatoria\n%%EOF\n";

            return [
                'estado' => EstadoDocumento::Verificado,
                'tamano_bytes' => strlen($contenido),
                'sha256' => hash('sha256', $contenido),
                'verificado_en' => app(RelojDeBaseDeDatos::class)->ahora(),
            ];
        });
    }
}
