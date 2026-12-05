<?php

namespace Database\Factories;

use App\Contracts\FirmadorDocumental;
use App\Enums\EstadoPostulacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\VersionPostulacion;
use App\Services\DatosDeConstancia;
use App\Services\HuellaDeExpediente;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Versiones con BelongsToTenant: por defecto crea una postulación ya enviada (sin versión) en la
 * misma municipalidad; `de($postulacion)` usa una existente. El `contenido` es el esquema 1 de
 * data-model.md con la identidad y el puesto reales y sin requisitos; la huella y el sello se
 * calculan con los mismos servicios que el envío, así que la verificación los reconoce. Hay que
 * llamarla dentro de un contexto (lee la postulación).
 *
 * @extends Factory<VersionPostulacion>
 */
class VersionPostulacionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'postulacion_id' => fn (array $atributos): int => Postulacion::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'estado' => EstadoPostulacion::Enviada,
                'revision' => 1,
                'revision_enviada' => 1,
                'ultima_version' => 1,
            ])->id,
            'numero' => 1,
            'revision' => 1,
            'puesto_id' => fn (array $atributos): int => $this->postulacion($atributos)->puesto_id,
            'enviada_en' => fn (): CarbonImmutable => app(RelojDeBaseDeDatos::class)->ahora(),
            'contenido' => fn (array $atributos): array => $this->contenido($this->postulacion($atributos), (int) $atributos['puesto_id']),
            'huella_expediente' => fn (array $atributos): string => app(HuellaDeExpediente::class)->calcular($atributos['contenido']),
            'sello' => fn (array $atributos): string => app(FirmadorDocumental::class)->sellar(new DatosDeConstancia(
                codigo: $this->postulacion($atributos)->codigo,
                numero: (int) $atributos['numero'],
                enviadaEn: $atributos['enviada_en'],
                huella: $atributos['huella_expediente'],
            ))->valor,
            'ip' => '203.0.113.10',
            'bonificacion_discapacidad' => false,
            'bonificacion_ffaa' => false,
        ];
    }

    public function de(Postulacion $postulacion): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $postulacion->tenant_id,
            'postulacion_id' => $postulacion->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function postulacion(array $atributos): Postulacion
    {
        return Postulacion::query()->with(['municipalidad', 'convocatoria', 'postulante'])->findOrFail($atributos['postulacion_id']);
    }

    /**
     * Contenido del esquema 1 (R-86) sin requisitos, bonificaciones ni aceptaciones.
     *
     * @return array<string, mixed>
     */
    private function contenido(Postulacion $postulacion, int $puestoId): array
    {
        $puesto = $postulacion->convocatoria->puestos()->findOrFail($puestoId);

        return [
            'esquema' => 1,
            'postulacion' => ['codigo' => $postulacion->codigo],
            'municipalidad' => ['razon_social' => $postulacion->municipalidad->razon_social],
            'convocatoria' => ['id' => $postulacion->convocatoria->id, 'codigo' => $postulacion->convocatoria->codigo],
            'puesto' => ['id' => $puesto->id, 'cargo' => $puesto->cargo],
            'identidad' => [
                'dni' => (string) $postulacion->postulante->dni,
                'nombres' => (string) $postulacion->postulante->nombres,
                'fecha_nacimiento' => $postulacion->postulante->fecha_nacimiento->format('Y-m-d'),
            ],
            'requisitos' => [],
            'bonificaciones' => [],
            'aceptaciones' => [],
        ];
    }
}
