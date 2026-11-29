<?php

namespace Database\Factories;

use App\Enums\EstadoDocumento;
use App\Enums\Rol;
use App\Enums\TipoComunicado;
use App\Enums\TipoDocumento;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Prorroga;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Prórrogas con BelongsToTenant: la convocatoria, el sustento, el comunicado y quien la
 * registra se crean en la misma municipalidad; `de($convocatoria)` usa una existente. Las
 * fechas salen de la hora de la BD: el cierre nuevo es dos días después del anterior.
 *
 * @extends Factory<Prorroga>
 */
class ProrrogaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ahora = app(RelojDeBaseDeDatos::class)->ahora();

        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->enPostulacion()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'cierre_anterior' => $ahora->addDay(),
            'cierre_nuevo' => $ahora->addDays(3),
            'reapertura' => false,
            'motivo' => 'Se amplía el plazo por la caída del servicio eléctrico en la provincia.',
            'registrada_por' => fn (array $atributos): int => User::factory()->create(['rol' => Rol::Rrhh, 'tenant_id' => $atributos['tenant_id']])->id,
            'documento_id' => fn (array $atributos): int => DocumentoConvocatoria::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'convocatoria_id' => $atributos['convocatoria_id'],
                'subido_por' => $atributos['registrada_por'],
                'tipo' => TipoDocumento::SustentoProrroga,
                'nombre' => 'Resolución de prórroga',
                'clave' => "tenants/{$atributos['tenant_id']}/convocatorias/{$atributos['convocatoria_id']}/".Str::uuid().'.pdf',
                'estado' => EstadoDocumento::Verificado,
                'tamano_bytes' => 1024,
                'sha256' => str_repeat('a', 64),
                'verificado_en' => $ahora,
            ])->id,
            'comunicado_id' => fn (array $atributos): int => Comunicado::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'convocatoria_id' => $atributos['convocatoria_id'],
                'publicado_por' => $atributos['registrada_por'],
                'documento_id' => $atributos['documento_id'],
                'tipo' => TipoComunicado::Prorroga,
                'titulo' => 'Prórroga del cierre de la postulación',
            ])->id,
            'registrada_en' => $ahora,
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }
}
