<?php

namespace App\Services;

use App\Enums\EstadoMunicipalidad;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Contexto público que lee el Worker del asistente virtual (FR-020, FR-021, R-122,
 * contracts/asistente §1). Sale de `CatalogoDeConvocatorias`, el único lector público entre
 * municipalidades (ADR-09), con sus mismos filtros: todo lo que no es borrador, también lo
 * cancelado, lo concluido y lo de municipalidades suspendidas o de baja, cada uno con su estado.
 * Solo datos públicos y ya formateados en hora de Lima, para que el modelo no convierta zonas
 * horarias. Sin IDs internos salvo dentro de las URL.
 *
 * El estado efectivo se calcula una vez por armado con la hora de la BD (lectura, no decisión de
 * plazo) y el resultado vive en la caché `asistente_cache_segundos`: con los 5 minutos de la
 * caché del borde, un cambio llega al asistente en hasta 10 minutos (FR-021). Si la caché falla,
 * se reporta y se responde con MySQL, como el catálogo.
 *
 * @phpstan-import-type DetalleDeLaPagina from CatalogoDeConvocatorias
 * @phpstan-import-type MunicipalidadPublica from CatalogoDeConvocatorias
 * @phpstan-import-type PuestoPublico from CatalogoDeConvocatorias
 * @phpstan-import-type PreguntaFrecuente from PreguntasFrecuentesDelAsistente
 * @phpstan-import-type BonificacionDeLey from PreguntasFrecuentesDelAsistente
 *
 * @phpstan-type MunicipalidadDelContexto array{slug: string, nombre: string, estado: string, aviso: string|null, url: string}
 * @phpstan-type PuestoDelContexto array{cargo: string, plazas: int, remuneracion: string, lugar: string, requisitos: list<array{grupo: string, items: list<string>}>}
 * @phpstan-type ConvocatoriaDelContexto array{
 *     municipalidad: string,
 *     municipalidad_slug: string,
 *     municipalidad_estado: string,
 *     codigo: string,
 *     objeto: string,
 *     estado: string,
 *     url: string,
 *     cronograma: list<array{etapa: string, inicio: string|null, fin: string|null}>,
 *     bonificaciones: list<string>,
 *     comunicados: list<array{titulo: string, fecha: string}>,
 *     puestos?: list<PuestoDelContexto>,
 * }
 * @phpstan-type Contexto array{
 *     generado_en: string,
 *     zona_horaria: string,
 *     preguntas_frecuentes: list<PreguntaFrecuente>,
 *     bonificaciones_de_ley: list<BonificacionDeLey>,
 *     municipalidades: list<MunicipalidadDelContexto>,
 *     convocatorias: list<ConvocatoriaDelContexto>,
 * }
 */
class ContextoDelAsistente
{
    /** Convocatorias con puestos que se entregan desde la página de una municipalidad. */
    public const int MAX_DE_LA_MUNICIPALIDAD = 10;

    /** Lo mismo que dice el aviso del portal (components/portal/aviso-municipalidad.tsx). */
    private const array AVISOS = [
        'suspendida' => 'Sus convocatorias siguen publicadas, pero por ahora no recibe postulaciones nuevas.',
        'de_baja' => 'Ya no usa MuniCAS. Sus convocatorias quedan publicadas solo como consulta.',
    ];

    private const array SIN_FILTROS = ['municipalidad' => null, 'provincia' => null, 'estado' => null, 'cargo' => null];

    public function __construct(
        private readonly CatalogoDeConvocatorias $catalogo,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly CronogramaDeLima $cronograma,
    ) {}

    /**
     * Con `$convocatoria` (de `$municipalidad`, si viene), su detalle con puestos; con
     * `$municipalidad`, sus convocatorias con puestos (10 como máximo); sin filtros, el índice
     * compacto, sin puestos, de `asistente_max_convocatorias`.
     *
     * @return Contexto
     */
    public function armar(?string $municipalidad, ?int $convocatoria): array
    {
        $clave = 'asistente-contexto:'.basename(base_path()).':'.($municipalidad ?? '-').':'.($convocatoria ?? '-');

        try {
            $enCache = Cache::get($clave);
        } catch (Throwable $falla) {
            report($falla);

            return $this->leer($municipalidad, $convocatoria);
        }

        if (is_array($enCache)) {
            /** @var Contexto $enCache */
            return $enCache;
        }

        $contexto = $this->leer($municipalidad, $convocatoria);

        try {
            Cache::put($clave, $contexto, (int) config('municas.asistente_cache_segundos'));
        } catch (Throwable $falla) {
            report($falla);
        }

        return $contexto;
    }

    /**
     * @return Contexto
     */
    private function leer(?string $municipalidad, ?int $convocatoria): array
    {
        $ahora = $this->reloj->ahora();
        [$elegidas, $conPuestos] = $this->elegir($municipalidad, $convocatoria, $ahora);

        $convocatorias = [];
        $municipalidades = [];

        foreach ($elegidas as [$slug, $id]) {
            $detalle = $this->catalogo->detalle($slug, $id, $ahora);

            if ($detalle === null) {
                continue;
            }

            $convocatorias[] = $this->convocatoria($detalle, $conPuestos);
            $municipalidades[$slug] ??= $this->municipalidad($detalle['municipalidad']);
        }

        if ($municipalidad !== null && ! isset($municipalidades[$municipalidad])) {
            $datos = $this->catalogo->municipalidad($municipalidad);

            if ($datos !== null) {
                $municipalidades[$municipalidad] = $this->municipalidad($datos);
            }
        }

        return [
            'generado_en' => $this->cronograma->paraLeer($ahora).' (hora de Lima)',
            'zona_horaria' => 'America/Lima',
            'preguntas_frecuentes' => PreguntasFrecuentesDelAsistente::PREGUNTAS,
            'bonificaciones_de_ley' => PreguntasFrecuentesDelAsistente::BONIFICACIONES_DE_LEY,
            'municipalidades' => array_values($municipalidades),
            'convocatorias' => $convocatorias,
        ];
    }

    /**
     * Convocatorias (`[slug, id]`) que entran al contexto y si llevan puestos. Una convocatoria
     * que no es de la municipalidad pedida se ignora y queda la página de la municipalidad.
     *
     * @return array{0: list<array{0: string, 1: int}>, 1: bool}
     */
    private function elegir(?string $municipalidad, ?int $convocatoria, CarbonImmutable $ahora): array
    {
        if ($convocatoria !== null) {
            foreach ($this->catalogo->indice() as $resumen) {
                $slug = $resumen['municipalidad']['slug'];

                if ($resumen['id'] === $convocatoria && ($municipalidad === null || $slug === $municipalidad)) {
                    return [[[$slug, $resumen['id']]], true];
                }
            }
        }

        if ($municipalidad !== null) {
            return [$this->enOrdenDelPortal($ahora, self::MAX_DE_LA_MUNICIPALIDAD, $municipalidad), true];
        }

        return [$this->enOrdenDelPortal($ahora, (int) config('municas.asistente_max_convocatorias')), false];
    }

    /**
     * Las primeras `$maximo` en el orden del portal (FR-029): primero las que reciben
     * postulaciones y luego las demás por fecha de publicación.
     *
     * @return list<array{0: string, 1: int}>
     */
    private function enOrdenDelPortal(CarbonImmutable $ahora, int $maximo, ?string $deLaMunicipalidad = null): array
    {
        $elegidas = [];

        for ($pagina = 1; count($elegidas) < $maximo; $pagina++) {
            $paginador = $this->catalogo->listar(self::SIN_FILTROS, $ahora, $pagina, $deLaMunicipalidad);

            foreach ($paginador->items() as $tarjeta) {
                $elegidas[] = [$tarjeta['municipalidad']['slug'], $tarjeta['id']];
            }

            if ($pagina >= $paginador->lastPage()) {
                break;
            }
        }

        return array_slice($elegidas, 0, max(0, $maximo));
    }

    /**
     * @param  DetalleDeLaPagina  $detalle
     * @return ConvocatoriaDelContexto
     */
    private function convocatoria(array $detalle, bool $conPuestos): array
    {
        $slug = $detalle['municipalidad']['slug'];
        $instante = fn (?string $iso): ?CarbonImmutable => $iso === null ? null : CarbonImmutable::parse($iso);

        $cronograma = [];

        foreach ($detalle['cronograma'] as $etapa) {
            $inicio = $instante($etapa['inicio_en']);
            $fin = $instante($etapa['fin_en']);

            if ($inicio !== null || $fin !== null) {
                $cronograma[] = [
                    'etapa' => $etapa['etiqueta'],
                    'inicio' => $inicio === null ? null : $this->cronograma->paraLeer($inicio),
                    // Todas las etapas con fin son plazos: la BD guarda el minuto siguiente.
                    'fin' => $fin === null ? null : $this->cronograma->paraLeer($fin, true),
                ];
            }
        }

        $bonificaciones = [];

        if ($detalle['bonificaciones']['discapacidad']) {
            $bonificaciones[] = PreguntasFrecuentesDelAsistente::BONIFICACIONES_DE_LEY[0]['nombre'];
        }

        if ($detalle['bonificaciones']['ffaa']) {
            $bonificaciones[] = PreguntasFrecuentesDelAsistente::BONIFICACIONES_DE_LEY[1]['nombre'];
        }

        $datos = [
            'municipalidad' => $detalle['municipalidad']['razon_social'],
            'municipalidad_slug' => $slug,
            'municipalidad_estado' => $detalle['municipalidad']['estado_etiqueta'],
            'codigo' => $detalle['codigo'],
            'objeto' => $detalle['objeto'],
            'estado' => $detalle['estado_etiqueta'],
            'url' => route('portal.convocatorias.show', [$slug, $detalle['id']]),
            'cronograma' => $cronograma,
            'bonificaciones' => $bonificaciones,
            'comunicados' => array_map(fn (array $comunicado): array => [
                'titulo' => $comunicado['titulo'],
                'fecha' => $this->cronograma->paraLeer(CarbonImmutable::parse($comunicado['publicado_en'])),
            ], $detalle['comunicados']),
        ];

        if (! $conPuestos) {
            return $datos;
        }

        return [...$datos, 'puestos' => array_map($this->puesto(...), $detalle['puestos'])];
    }

    /**
     * @param  PuestoPublico  $puesto
     * @return PuestoDelContexto
     */
    private function puesto(array $puesto): array
    {
        return [
            'cargo' => $puesto['cargo'],
            'plazas' => $puesto['plazas'],
            'remuneracion' => FormatoDeSoles::remuneracion($puesto['remuneracion_centimos']),
            'lugar' => $puesto['lugar_prestacion'],
            'requisitos' => array_map(fn (array $grupo): array => [
                'grupo' => $grupo['etiqueta'],
                'items' => array_column($grupo['items'], 'descripcion'),
            ], $puesto['requisitos']),
        ];
    }

    /**
     * @param  MunicipalidadPublica  $municipalidad
     * @return MunicipalidadDelContexto
     */
    private function municipalidad(array $municipalidad): array
    {
        return [
            'slug' => $municipalidad['slug'],
            'nombre' => $municipalidad['razon_social'],
            'estado' => $municipalidad['estado_etiqueta'],
            'aviso' => $municipalidad['estado'] === EstadoMunicipalidad::Activa->value ? null : self::AVISOS[$municipalidad['estado']] ?? null,
            'url' => route('portal.municipalidad', $municipalidad['slug']),
        ];
    }
}
