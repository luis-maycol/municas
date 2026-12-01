<?php

namespace Database\Factories;

use App\Enums\ClaveTextoLegal;
use App\Enums\EstadoDocumento;
use App\Enums\EstadoPostulacion;
use App\Enums\GrupoRequisito;
use App\Enums\TipoAceptacion;
use App\Enums\TipoDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Models\TextoLegal;
use App\Models\VersionPostulacion;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Postulaciones con BelongsToTenant: la convocatoria y el puesto se crean en la misma
 * municipalidad, y el postulante es una cuenta global nueva; `de($puesto)` usa un puesto
 * existente. Estados: `borrador()` (por defecto), `enviada()` (con su versión 1 vigente),
 * `retirada()` y `completoPara($puesto)`, un borrador listo para enviar. Hay que llamarla
 * dentro de un contexto global declarado (crea la cuenta del postulante).
 *
 * @extends Factory<Postulacion>
 */
class PostulacionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'puesto_id' => fn (array $atributos): int => Puesto::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'convocatoria_id' => $atributos['convocatoria_id'],
            ])->id,
            'postulante_id' => Postulante::factory(),
            'codigo' => fn (): string => Postulacion::codigoNuevo(),
            'estado' => EstadoPostulacion::Borrador,
            'borrador' => ['respuestas' => [], 'bonificaciones' => [], 'declaraciones' => []],
            'revision' => 0,
            'ultima_version' => 0,
        ];
    }

    public function de(Puesto $puesto): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $puesto->tenant_id,
            'convocatoria_id' => $puesto->convocatoria_id,
            'puesto_id' => $puesto->id,
        ]);
    }

    public function borrador(): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoPostulacion::Borrador,
            'revision_enviada' => null,
            'ultima_version' => 0,
        ]);
    }

    /**
     * Enviada en la revisión 1, con su versión 1 vigente (creada después de la postulación).
     */
    public function enviada(): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoPostulacion::Enviada,
            'revision' => 1,
            'revision_enviada' => 1,
            'ultima_version' => 1,
        ])->afterCreating(function (Postulacion $postulacion): void {
            $version = VersionPostulacion::factory()->de($postulacion)->create(['numero' => 1, 'revision' => 1]);

            $postulacion->forceFill([
                'version_vigente_id' => $version->id,
                'puesto_vigente_id' => $version->puesto_id,
                'primer_envio_en' => $version->enviada_en,
                'ultimo_envio_en' => $version->enviada_en,
            ])->save();
        });
    }

    /**
     * Enviada y luego retirada: el retiro sube la revisión (R-85).
     */
    public function retirada(): static
    {
        return $this->enviada()->state(fn (): array => [
            'estado' => EstadoPostulacion::Retirada,
            'revision' => 2,
            'retirada_en' => app(RelojDeBaseDeDatos::class)->ahora(),
        ]);
    }

    /**
     * Borrador completo para ese puesto (R-85): una declaración en cada requisito, un sustento
     * verificado en cada requisito que no es de conocimientos, y marcadas las declaraciones de
     * ley vigentes, el consentimiento y los formatos verificados de la convocatoria. La huella
     * de cada texto es la del texto con la razón social de la municipalidad (R-89).
     */
    public function completoPara(Puesto $puesto): static
    {
        return $this->de($puesto)->borrador()->state(function () use ($puesto): array {
            $requisitos = $puesto->requisitos()->get();

            return [
                'borrador' => [
                    'respuestas' => $requisitos->mapWithKeys(fn (Requisito $requisito): array => [
                        $requisito->id => ['declaracion' => 'Cumplo este requisito.', 'formaciones' => [], 'experiencias' => []],
                    ])->all(),
                    'bonificaciones' => [],
                    'declaraciones' => $this->declaracionesVigentes($puesto),
                ],
                'revision' => 1,
            ];
        })->afterCreating(function (Postulacion $postulacion) use ($puesto): void {
            $puesto->requisitos()->get()
                ->reject(fn (Requisito $requisito): bool => $requisito->grupo === GrupoRequisito::Conocimientos)
                ->each(fn (Requisito $requisito): Sustento => Sustento::factory()->de($postulacion)->paraRequisito($requisito)->verificado()->create());
        });
    }

    /**
     * Declaraciones de ley y consentimiento vigentes, más los formatos verificados vigentes.
     *
     * @return list<array{tipo: string, referencia: int, sha256: string}>
     */
    private function declaracionesVigentes(Puesto $puesto): array
    {
        $municipalidad = Municipalidad::query()->findOrFail($puesto->tenant_id);
        $declaraciones = [];

        foreach (ClaveTextoLegal::cases() as $clave) {
            $texto = TextoLegal::query()->where('clave', $clave)->orderByDesc('vigente_desde')->firstOrFail();

            $declaraciones[] = [
                'tipo' => ($clave === ClaveTextoLegal::ConsentimientoDatos ? TipoAceptacion::ConsentimientoDatos : TipoAceptacion::DeclaracionLey)->value,
                'referencia' => $texto->id,
                'sha256' => hash('sha256', str_replace('{municipalidad}', $municipalidad->razon_social, $texto->contenido)),
            ];
        }

        $formatos = DocumentoConvocatoria::query()
            ->where('convocatoria_id', $puesto->convocatoria_id)
            ->where('tipo', TipoDocumento::FormatoDeclaracion)
            ->where('estado', EstadoDocumento::Verificado)
            ->whereNull('reemplazado_en')
            ->orderBy('id')
            ->get();

        foreach ($formatos as $formato) {
            $declaraciones[] = ['tipo' => TipoAceptacion::FormatoConvocatoria->value, 'referencia' => $formato->id, 'sha256' => (string) $formato->sha256];
        }

        return $declaraciones;
    }
}
