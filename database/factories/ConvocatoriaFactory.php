<?php

namespace Database\Factories;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Convocatorias con BelongsToTenant: se crean con `tenant_id` explícito dentro de un contexto
 * global declarado (sinAislamiento) o con la municipalidad actual establecida. Por defecto es un
 * borrador sin cronograma; `completa()` le da un cronograma válido a partir de la hora de la BD
 * que lee la prueba (las pruebas de plazo nunca usan travelTo(): no mueve el reloj de MySQL).
 *
 * @extends Factory<Convocatoria>
 */
class ConvocatoriaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'codigo' => 'CAS N.° '.fake()->unique()->numberBetween(1, 999999).'-2026',
            'objeto' => 'Contratar personal bajo el régimen CAS para '.fake()->randomElement([
                'la Subgerencia de Recursos Humanos',
                'la Gerencia de Desarrollo Social',
                'la Oficina de Tecnologías de la Información',
                'la Subgerencia de Obras Públicas',
            ]).'.',
            'estado' => EstadoConvocatoria::Borrador,
            'version' => 1,
            'origen_id' => null,
            'bonificacion_discapacidad' => true,
            'bonificacion_ffaa' => true,
            'afectada_por_suspension' => false,
        ];
    }

    /**
     * Cronograma completo y en orden desde el día siguiente a `$ahora` (hora de la BD): 14 días
     * de difusión (más de 10 hábiles), 5 de postulación y las etapas posteriores. Los inicios son
     * a las 08:00 de Lima (13:00 UTC) y los fines a las 00:00 de Lima del día siguiente al
     * último incluido (05:00 UTC), como los guarda el formulario (R-63).
     */
    public function completa(CarbonImmutable $ahora): static
    {
        $dia = $ahora->utc()->addDay()->startOfDay();
        $inicio = fn (int $dias): CarbonImmutable => $dia->addDays($dias)->setTime(13, 0);
        $fin = fn (int $dias): CarbonImmutable => $dia->addDays($dias)->setTime(5, 0);

        return $this->state(fn (): array => [
            'difusion_inicio_en' => $inicio(0),
            'difusion_fin_en' => $fin(14),
            'postulacion_inicio_en' => $inicio(14),
            'postulacion_cierre_en' => $fin(19),
            'curricular_inicio_en' => $inicio(19),
            'curricular_fin_en' => $fin(22),
            'resultados_curriculares_en' => $inicio(22),
            'reclamos_inicio_en' => $inicio(22),
            'reclamos_fin_en' => $fin(24),
            'absolucion_inicio_en' => $inicio(24),
            'absolucion_fin_en' => $fin(26),
            'entrevista_inicio_en' => $inicio(26),
            'entrevista_fin_en' => $fin(29),
            'resultados_finales_en' => $inicio(29),
        ]);
    }

    public function publicada(): static
    {
        return $this->conEstado(EstadoConvocatoria::Publicada);
    }

    public function enPostulacion(): static
    {
        return $this->conEstado(EstadoConvocatoria::EnPostulacion);
    }

    public function cerrada(): static
    {
        return $this->conEstado(EstadoConvocatoria::Cerrada);
    }

    public function enEvaluacion(): static
    {
        return $this->conEstado(EstadoConvocatoria::EnEvaluacion);
    }

    public function cancelada(): static
    {
        return $this->conEstado(EstadoConvocatoria::Cancelada)->state(fn (): array => [
            'cancelada_en' => app(RelojDeBaseDeDatos::class)->ahora(),
        ]);
    }

    /**
     * Estado posterior al borrador: todo estado así tiene fecha de publicación (CHECK de
     * `convocatorias`). Las fechas del cronograma no cambian: la prueba las fija si las necesita.
     */
    private function conEstado(EstadoConvocatoria $estado): static
    {
        return $this->state(fn (): array => [
            'estado' => $estado,
            'publicada_en' => app(RelojDeBaseDeDatos::class)->ahora(),
        ]);
    }
}
