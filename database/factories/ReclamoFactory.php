<?php

namespace Database\Factories;

use App\Enums\EstadoReclamo;
use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Puesto;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Reclamos con BelongsToTenant: por defecto «presentado», con una publicación y una postulación
 * enviada de la misma convocatoria; `deConvocatoria($convocatoria)` usa una existente (con un
 * puesto suyo). Estados: `fundado()` e `infundado()`, con respuesta y hora de resolución.
 *
 * @extends Factory<Reclamo>
 */
class ReclamoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'publicacion_id' => fn (array $atributos): int => Publicacion::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'convocatoria_id' => $atributos['convocatoria_id'],
            ])->id,
            'postulacion_id' => fn (array $atributos): int => Postulacion::factory()->de($this->puesto($atributos))->enviada()->create()->id,
            'texto' => 'Solicito que se revise la marca de mi requisito de formación: adjunté el título.',
            'presentado_en' => fn () => app(RelojDeBaseDeDatos::class)->ahora(),
            'estado' => EstadoReclamo::Presentado,
        ];
    }

    public function deConvocatoria(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }

    public function fundado(string $respuesta = 'Se revisó el expediente y se corrige la marca.'): static
    {
        return $this->resuelto(EstadoReclamo::Fundado, $respuesta);
    }

    public function infundado(string $respuesta = 'Se revisó el expediente y la marca se mantiene.'): static
    {
        return $this->resuelto(EstadoReclamo::Infundado, $respuesta);
    }

    private function resuelto(EstadoReclamo $estado, string $respuesta): static
    {
        return $this->state(fn (array $atributos): array => [
            'estado' => $estado,
            'respuesta' => $respuesta,
            'resuelto_por' => User::factory()->create(['rol' => Rol::Evaluador, 'tenant_id' => $atributos['tenant_id']])->id,
            'resuelto_en' => app(RelojDeBaseDeDatos::class)->ahora(),
        ]);
    }

    /**
     * Primer puesto de la convocatoria, o uno nuevo si no tiene.
     *
     * @param  array<string, mixed>  $atributos
     */
    private function puesto(array $atributos): Puesto
    {
        return Puesto::query()->where('convocatoria_id', $atributos['convocatoria_id'])->orderBy('orden')->orderBy('id')->first()
            ?? Puesto::factory()->create(['tenant_id' => $atributos['tenant_id'], 'convocatoria_id' => $atributos['convocatoria_id']]);
    }
}
