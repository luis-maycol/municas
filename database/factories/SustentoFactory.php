<?php

namespace Database\Factories;

use App\Enums\EstadoSustento;
use App\Enums\TipoBonificacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Sustentos con BelongsToTenant: la postulación se crea en la misma municipalidad y el
 * requisito, en el puesto de esa postulación; `de($postulacion)` y `paraRequisito()` usan unos
 * existentes. La clave sigue la Regla 4. Por defecto es `pendiente`, con el tamaño y el SHA-256
 * declarados del PDF mínimo de las pruebas (`CONTENIDO`). La factory no escribe el objeto en el
 * disco: la prueba lo pone si lo necesita. Hay que llamarla dentro de un contexto.
 *
 * @extends Factory<Sustento>
 */
class SustentoFactory extends Factory
{
    /** PDF mínimo cuyo tamaño y huella se declaran. */
    public const string CONTENIDO = "%PDF-1.7\n% Sustento del postulante\n%%EOF\n";

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'postulacion_id' => fn (array $atributos): int => Postulacion::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'requisito_id' => fn (array $atributos): int => Requisito::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'puesto_id' => $this->postulacion($atributos)->puesto_id,
            ])->id,
            'bonificacion' => null,
            'nombre' => 'sustento.pdf',
            'clave' => fn (array $atributos): string => "tenants/{$atributos['tenant_id']}/convocatorias/{$this->postulacion($atributos)->convocatoria_id}/".Str::uuid().'.pdf',
            'tamano_declarado_bytes' => strlen(self::CONTENIDO),
            'sha256_declarado' => hash('sha256', self::CONTENIDO),
            'estado' => EstadoSustento::Pendiente,
        ];
    }

    public function de(Postulacion $postulacion): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $postulacion->tenant_id,
            'postulacion_id' => $postulacion->id,
        ]);
    }

    public function paraRequisito(Requisito $requisito): static
    {
        return $this->state(fn (): array => ['requisito_id' => $requisito->id, 'bonificacion' => null]);
    }

    public function paraBonificacion(TipoBonificacion $bonificacion): static
    {
        return $this->state(fn (): array => ['requisito_id' => null, 'bonificacion' => $bonificacion]);
    }

    public function pendiente(): static
    {
        return $this->state(fn (): array => ['estado' => EstadoSustento::Pendiente]);
    }

    public function subido(): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoSustento::Subido,
            'subido_en' => app(RelojDeBaseDeDatos::class)->ahora(),
        ]);
    }

    /**
     * Verificado: el tamaño y el SHA-256 reales coinciden con los declarados (`CHECK`).
     */
    public function verificado(): static
    {
        return $this->state(function (array $atributos): array {
            $ahora = app(RelojDeBaseDeDatos::class)->ahora();

            return [
                'estado' => EstadoSustento::Verificado,
                'tamano_bytes' => $atributos['tamano_declarado_bytes'],
                'sha256' => $atributos['sha256_declarado'],
                'paginas' => null,
                'subido_en' => $ahora,
                'verificado_en' => $ahora,
            ];
        });
    }

    public function rechazado(string $motivo = 'El archivo no es un PDF.'): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoSustento::Rechazado,
            'motivo_rechazo' => $motivo,
            'subido_en' => app(RelojDeBaseDeDatos::class)->ahora(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function postulacion(array $atributos): Postulacion
    {
        return Postulacion::query()->findOrFail($atributos['postulacion_id']);
    }
}
