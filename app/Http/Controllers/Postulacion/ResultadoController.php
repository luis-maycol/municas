<?php

namespace App\Http\Controllers\Postulacion;

use App\Enums\EstadoPostulacion;
use App\Enums\EtapaDeResultados;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resultados de la postulación del postulante en sesión, etapa por etapa (FR-027, R-111). Lee solo
 * `publicaciones` y `resultados_publicados`: una etapa sin publicar dice «En evaluación» y no se
 * toca ninguna tabla de evaluación, así que no puede filtrarse nada antes de tiempo. Lo publicado
 * incluye el detalle privado (observaciones de los requisitos no cumplidos, decisión de las
 * bonificaciones) y el plazo de reclamos, que viaja en UTC junto con la hora del servidor.
 */
class ResultadoController extends Controller
{
    use ConPostulacionDelPostulante;

    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, RelojDeBaseDeDatos $reloj): Response
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);
        abort_unless($postulacion->estado === EstadoPostulacion::Enviada, 404);

        $ahora = $reloj->ahora();
        $vigentes = Publicacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->orderBy('numero')
            ->get()
            ->keyBy(fn (Publicacion $publicacion): string => $publicacion->etapa->value);
        $resultados = ResultadoPublicado::query()
            ->whereIn('publicacion_id', $vigentes->pluck('id'))
            ->where('postulacion_id', $postulacion->id)
            ->get()
            ->keyBy('publicacion_id');

        $reclamos = Reclamo::query()
            ->where('postulacion_id', $postulacion->id)
            ->orderBy('publicacion_id')
            ->get();
        $etapas = [];

        foreach (EtapaDeResultados::cases() as $etapa) {
            $publicacion = $vigentes->get($etapa->value);

            // La entrevista solo aparece si se publicó por separado (FR-034).
            if ($publicacion === null && $etapa === EtapaDeResultados::Entrevista) {
                continue;
            }

            $resultado = $publicacion === null ? null : $resultados->get($publicacion->id);
            $etapas[] = $publicacion === null || $resultado === null
                ? ['etapa' => $etapa->value, 'etiqueta' => $etapa->etiqueta(), 'publicada' => false]
                : $this->etapaPublicada($etapa, $publicacion, $resultado, $ahora, $reclamos);
        }

        return Inertia::render('postulacion/resultados', [
            'municipalidad' => ['slug' => $municipalidad->slug, 'razon_social' => $municipalidad->razon_social],
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo],
            'codigo' => $postulacion->codigoVisible(),
            'etapas' => $etapas,
            'hora_servidor' => $ahora->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ]);
    }

    /**
     * @param  Collection<int, Reclamo>  $reclamos
     * @return array<string, mixed>
     */
    private function etapaPublicada(EtapaDeResultados $etapa, Publicacion $publicacion, ResultadoPublicado $resultado, CarbonImmutable $ahora, Collection $reclamos): array
    {
        $inicio = $publicacion->reclamos_inicio_en;
        $fin = $publicacion->reclamos_fin_en;

        return [
            'etapa' => $etapa->value,
            'etiqueta' => $etapa->etiqueta(),
            'publicada' => true,
            'publicacion_id' => $publicacion->id,
            'publicacion' => [
                'numero' => $publicacion->numero,
                'publicada_en' => $publicacion->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'actualizada' => $publicacion->numero > 1,
            ],
            'resultado' => $resultado->resultado,
            'resultado_etiqueta' => $etapa->etiquetaDelResultado($resultado->resultado),
            'publico' => $resultado->publico === [] ? new \stdClass : $resultado->publico,
            // Siempre la misma forma: los finales no traen requisitos ni bonificaciones decididas.
            'detalle' => [
                'requisitos' => array_values((array) ($resultado->detalle['requisitos'] ?? [])),
                'bonificaciones' => array_values((array) ($resultado->detalle['bonificaciones'] ?? [])),
            ],
            'plazo' => [
                'inicio' => $inicio?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'fin' => $fin?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'abierto' => $inicio !== null && $fin !== null && $inicio <= $ahora && $ahora < $fin,
            ],
            'puede_reclamar' => $resultado->puede_reclamar,
            'reclamo' => $this->reclamo($reclamos->firstWhere('publicacion_id', $publicacion->id)),
            'reclamos_anteriores' => $reclamos
                ->filter(fn (Reclamo $reclamo): bool => $reclamo->publicacion_id !== $publicacion->id && Publicacion::query()->whereKey($reclamo->publicacion_id)->where('etapa', $etapa)->exists())
                ->map(fn (Reclamo $reclamo): array => $this->reclamo($reclamo) ?? [])
                ->values()
                ->all(),
        ];
    }

    /**
     * El reclamo del postulante tal como se le muestra: su número, el texto, el estado y la respuesta.
     *
     * @return array<string, mixed>|null
     */
    private function reclamo(?Reclamo $reclamo): ?array
    {
        if ($reclamo === null) {
            return null;
        }

        return [
            'id' => $reclamo->id,
            'numero' => $reclamo->numeroVisible(),
            'texto' => $reclamo->texto,
            'presentado_en' => $reclamo->presentado_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'estado' => $reclamo->estado->value,
            'estado_etiqueta' => $reclamo->estado->etiqueta(),
            'respuesta' => $reclamo->respuesta,
            'resuelto_en' => $reclamo->resuelto_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }
}
