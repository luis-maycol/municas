<?php

namespace Database\Factories;

use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Actas con BelongsToTenant: la convocatoria y la cuenta de RRHH se crean en la misma
 * municipalidad; `de($convocatoria)` usa una existente. Por defecto, la curricular número 1 con
 * una instantánea vacía y una huella arbitraria; las pruebas que comparan la huella la pasan.
 *
 * @extends Factory<Acta>
 */
class ActaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'etapa' => EtapaDeResultados::Curricular,
            'numero' => 1,
            'resultados' => ['etapa' => 'curricular', 'puestos' => [], 'comite' => []],
            'huella_resultados' => fn (): string => hash('sha256', fake()->uuid()),
            'generada_por' => fn (array $atributos): int => User::factory()->create(['rol' => Rol::Rrhh, 'tenant_id' => $atributos['tenant_id']])->id,
            'generada_en' => fn () => app(RelojDeBaseDeDatos::class)->ahora(),
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }

    /**
     * Con el PDF ya generado, con su clave, tamaño y huella.
     */
    public function conPdf(): static
    {
        return $this->state(function (array $atributos): array {
            $contenido = "%PDF-1.7\n% Acta\n%%EOF\n";

            return [
                'pdf_clave' => "tenants/{$atributos['tenant_id']}/convocatorias/{$atributos['convocatoria_id']}/".fake()->uuid().'.pdf',
                'pdf_bytes' => strlen($contenido),
                'pdf_sha256' => hash('sha256', $contenido),
                'pdf_generado_en' => app(RelojDeBaseDeDatos::class)->ahora(),
            ];
        });
    }
}
