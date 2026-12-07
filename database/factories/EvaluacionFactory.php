<?php

namespace Database\Factories;

use App\Enums\EstadoCurricular;
use App\Enums\Rol;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Evaluaciones con BelongsToTenant: por defecto crea una postulación enviada en la misma
 * municipalidad y toma de su versión vigente el puesto; `de($postulacion)` usa una existente.
 * Estados curriculares (con las marcas que les corresponden por cada requisito del puesto):
 * `sinEvaluar()` (por defecto), `enCurso()` (solo el primer requisito marcado), `apta()` (todos
 * cumplen) y `noApta()` (el primer requisito no cumple, con observación). Hay que llamarla
 * dentro de un contexto global declarado.
 *
 * @extends Factory<Evaluacion>
 */
class EvaluacionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'postulacion_id' => fn (array $atributos): int => Postulacion::factory()->enviada()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'convocatoria_id' => fn (array $atributos): int => $this->postulacion($atributos)->convocatoria_id,
            'version_postulacion_id' => fn (array $atributos): int => (int) $this->postulacion($atributos)->version_vigente_id,
            'puesto_id' => fn (array $atributos): int => (int) $this->postulacion($atributos)->puesto_vigente_id,
            'estado_curricular' => EstadoCurricular::SinEvaluar,
            'version' => 1,
        ];
    }

    public function de(Postulacion $postulacion): static
    {
        $postulacion->refresh();

        return $this->state(fn (): array => [
            'tenant_id' => $postulacion->tenant_id,
            'convocatoria_id' => $postulacion->convocatoria_id,
            'postulacion_id' => $postulacion->id,
            'version_postulacion_id' => $postulacion->version_vigente_id,
            'puesto_id' => $postulacion->puesto_vigente_id ?? $postulacion->puesto_id,
        ]);
    }

    public function sinEvaluar(): static
    {
        return $this->state(fn (): array => ['estado_curricular' => EstadoCurricular::SinEvaluar]);
    }

    public function enCurso(): static
    {
        return $this->state(fn (): array => ['estado_curricular' => EstadoCurricular::EnCurso])
            ->afterCreating(fn (Evaluacion $evaluacion) => $this->marcar($evaluacion, 1, []));
    }

    public function apta(): static
    {
        return $this->state(fn (): array => ['estado_curricular' => EstadoCurricular::Apta])
            ->afterCreating(fn (Evaluacion $evaluacion) => $this->marcar($evaluacion, null, []));
    }

    public function noApta(string $observacion = 'No acredita el requisito.'): static
    {
        return $this->state(fn (): array => ['estado_curricular' => EstadoCurricular::NoApta])
            ->afterCreating(fn (Evaluacion $evaluacion) => $this->marcar($evaluacion, null, [0 => $observacion]));
    }

    /**
     * Marca los requisitos del puesto en su orden: «cumple», salvo los índices de `$noCumplen`
     * (índice => observación). `$cantidad` limita cuántos requisitos se marcan.
     *
     * @param  array<int, string>  $noCumplen
     */
    private function marcar(Evaluacion $evaluacion, ?int $cantidad, array $noCumplen): void
    {
        $evaluador = User::factory()->create(['rol' => Rol::Evaluador, 'tenant_id' => $evaluacion->tenant_id]);
        $requisitos = Requisito::query()->where('puesto_id', $evaluacion->puesto_id)->orderBy('orden')->orderBy('id')->get();

        foreach ($cantidad === null ? $requisitos : $requisitos->take($cantidad) as $indice => $requisito) {
            MarcaRequisito::factory()->de($evaluacion)->create([
                'requisito_id' => $requisito->id,
                'cumple' => ! array_key_exists($indice, $noCumplen),
                'observacion' => $noCumplen[$indice] ?? null,
                'marcado_por' => $evaluador->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function postulacion(array $atributos): Postulacion
    {
        return Postulacion::query()->findOrFail($atributos['postulacion_id']);
    }
}
