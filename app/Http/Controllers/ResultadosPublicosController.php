<?php

namespace App\Http\Controllers;

use App\Enums\CondicionFinal;
use App\Enums\EstadoConvocatoria;
use App\Enums\EtapaDeResultados;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Puesto;
use App\Models\ResultadoPublicado;
use App\Services\ArmadoDeCalculo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * Resultados publicados de una convocatoria, sin sesión (FR-025, FR-026, FR-028, SC-006, SC-008,
 * R-107). El middleware `municipalidad` fija el tenant desde el identificador corto, así que una
 * convocatoria de otra municipalidad responde 404 sin leer entre municipalidades. Lee solo las
 * filas congeladas de `resultados_publicados`: nombres, DNI parcial, resultado y puntajes públicos,
 * nunca el `detalle` (observaciones, sustentos, bonificación declarada y no aceptada). Pagina de a
 * `resultados_por_pagina` por puesto y etapa (`?etapa=&puesto=&page=`). La ruta lleva `sin.indexar`,
 * `sin.cache` y `leer.primary`: se ve la publicación nueva en la siguiente carga y ningún
 * buscador la indexa.
 */
class ResultadosPublicosController extends Controller
{
    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria): Response
    {
        abort_if($convocatoria->estado === EstadoConvocatoria::Borrador, 404);

        $publicaciones = Publicacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->orderBy('numero')
            ->get();

        abort_if($publicaciones->isEmpty(), 404);

        $etapas = $this->etapas($publicaciones);
        // Sin `?etapa=`, la página abre en la última etapa publicada: es la que busca quien llega por el enlace.
        $actual = collect($etapas)->firstWhere('etapa', $request->string('etapa')->toString()) ?? collect($etapas)->last();
        abort_if($actual === null, 404);
        $vigente = $publicaciones->where('etapa', EtapaDeResultados::from($actual['etapa']))->sortByDesc('numero')->firstOrFail();

        $totales = ResultadoPublicado::query()
            ->where('publicacion_id', $vigente->id)
            ->toBase()
            ->selectRaw('puesto_id, count(*) as total')
            ->groupBy('puesto_id')
            ->pluck('total', 'puesto_id');
        $conGanador = $vigente->etapa === EtapaDeResultados::Finales
            ? ResultadoPublicado::query()->where('publicacion_id', $vigente->id)->where('resultado', CondicionFinal::Ganador->value)->distinct()->pluck('puesto_id')->all()
            : null;
        $puestos = $convocatoria->puestos()->whereIn('id', $totales->keys())->orderBy('orden')->orderBy('id')->get();
        $elegido = $puestos->firstWhere('id', $request->integer('puesto')) ?? $puestos->first();

        return Inertia::render('portal/resultados', [
            'municipalidad' => [
                'slug' => $municipalidad->slug,
                'razon_social' => $municipalidad->razon_social,
                'logo_url' => $municipalidad->logo_ruta === null
                    ? null
                    : Storage::disk(config()->string('filesystems.default'))->url($municipalidad->logo_ruta),
            ],
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo],
            'etapas' => $etapas,
            'etapa_actual' => $actual['etapa'],
            'pesos' => $vigente->etapa === EtapaDeResultados::Finales ? $this->pesos($vigente, $convocatoria) : null,
            'puestos' => $puestos->map(fn (Puesto $puesto): array => [
                'id' => $puesto->id,
                'cargo' => $puesto->cargo,
                'plazas' => $puesto->plazas,
                'total' => (int) $totales[$puesto->id],
                'desierto' => $conGanador !== null && ! in_array($puesto->id, $conGanador, true),
            ])->values()->all(),
            'puesto_actual' => $elegido?->id,
            'resultados' => $elegido === null ? null : $this->pagina($vigente, $elegido, max(1, $request->integer('page', 1))),
        ]);
    }

    /**
     * Pesos de la curricular y de la entrevista con los que se calcularon los finales: los del acta
     * publicada o, si es anterior a que el acta los guardara, los de la configuración de la
     * convocatoria.
     *
     * @return array{curricular: int, entrevista: int}
     */
    private function pesos(Publicacion $vigente, Convocatoria $convocatoria): array
    {
        $delActa = data_get($vigente->acta()->first()?->resultados, 'pesos');

        if (is_array($delActa)) {
            return ['curricular' => (int) $delActa['curricular'], 'entrevista' => (int) $delActa['entrevista']];
        }

        $configuracion = app(ArmadoDeCalculo::class)->configuracion($convocatoria);

        return ['curricular' => $configuracion->pesoCurricular, 'entrevista' => $configuracion->pesoEntrevista];
    }

    /**
     * La publicación vigente de cada etapa, con la fecha de la original y la de la última
     * actualización («Actualizado el …» si es una nueva publicación).
     *
     * @param  Collection<int, Publicacion>  $publicaciones  ordenadas por número
     * @return list<array<string, mixed>>
     */
    private function etapas(Collection $publicaciones): array
    {
        $filas = [];

        foreach (EtapaDeResultados::cases() as $etapa) {
            $deLaEtapa = $publicaciones->where('etapa', $etapa);

            if ($deLaEtapa->isEmpty()) {
                continue;
            }

            $original = $deLaEtapa->firstOrFail();
            $vigente = $deLaEtapa->sortByDesc('numero')->firstOrFail();

            $filas[] = [
                'etapa' => $etapa->value,
                'etiqueta' => $etapa->etiqueta(),
                'numero' => $vigente->numero,
                'publicada_en' => $original->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'actualizada_en' => $vigente->numero > 1 ? $vigente->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z') : null,
                'plazo_reclamos' => [
                    'inicio' => $vigente->reclamos_inicio_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    'fin' => $vigente->reclamos_fin_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                ],
            ];
        }

        return $filas;
    }

    /**
     * @return array{data: list<array<string, mixed>>, pagina: int, ultima_pagina: int, total: int, por_pagina: int}
     */
    private function pagina(Publicacion $publicacion, Puesto $puesto, int $pagina): array
    {
        $porPagina = (int) config('municas.resultados_por_pagina');
        $paginador = ResultadoPublicado::query()
            ->where('publicacion_id', $publicacion->id)
            ->where('puesto_id', $puesto->id)
            ->orderBy('posicion')
            ->paginate($porPagina, ['codigo', 'nombres', 'dni_parcial', 'resultado', 'publico', 'orden_merito'], 'page', $pagina);

        return [
            'data' => array_values($paginador->getCollection()->map(fn (ResultadoPublicado $resultado): array => [
                'codigo' => $resultado->codigo,
                'nombres' => $resultado->nombres,
                'dni_parcial' => $resultado->dni_parcial,
                'resultado' => $resultado->resultado,
                'resultado_etiqueta' => $publicacion->etapa->etiquetaDelResultado($resultado->resultado),
                'publico' => $resultado->publico === [] ? new stdClass : $resultado->publico,
                'orden_merito' => $resultado->orden_merito,
            ])->all()),
            'pagina' => $paginador->currentPage(),
            'ultima_pagina' => $paginador->lastPage(),
            'total' => $paginador->total(),
            'por_pagina' => $porPagina,
        ];
    }
}
