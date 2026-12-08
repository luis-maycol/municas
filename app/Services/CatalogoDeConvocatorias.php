<?php

namespace App\Services;

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoDocumento;
use App\Enums\GrupoRequisito;
use App\Enums\TipoDocumento;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\Requisito;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Único punto de lectura pública de convocatorias entre municipalidades (ADR-09, R-69, R-70,
 * contracts/servicios-y-trabajos.md). Lee dentro de `MunicipalidadActual::sinAislamiento()`, solo
 * convocatorias que no son borrador, y devuelve arreglos con campos públicos: nunca el comité, la
 * versión, las claves de almacenamiento ni documentos pendientes, rechazados o reemplazados. No
 * escribe datos.
 *
 * Sigue el patrón de `CatalogoDePlanes`: el índice y cada detalle viven en la caché; si falta, se
 * leen del Primary y se guardan con un vencimiento de seguridad; si la caché falla al leer o al
 * guardar, se reporta y se responde con MySQL. El estado efectivo, que cambia con el tiempo, se
 * calcula fuera de la caché con la hora de la BD que recibe (R-64). Las acciones que cambian
 * algo visible borran la caché después del commit.
 *
 * @phpstan-type MunicipalidadPublica array{slug: string, razon_social: string, logo_url: string|null, estado: string, estado_etiqueta: string}
 * @phpstan-type ProvinciaPublica array{codigo: string, nombre: string}
 * @phpstan-type ResumenPublico array{
 *     id: int,
 *     codigo: string,
 *     estado: string,
 *     publicada_en: string|null,
 *     postulacion_inicio_en: string|null,
 *     postulacion_cierre_en: string|null,
 *     curricular_inicio_en: string|null,
 *     cargos: list<string>,
 *     municipalidad: MunicipalidadPublica,
 *     provincia: ProvinciaPublica|null,
 * }
 * @phpstan-type TarjetaPublica array{
 *     id: int,
 *     codigo: string,
 *     municipalidad: MunicipalidadPublica,
 *     provincia: ProvinciaPublica|null,
 *     cargos: list<string>,
 *     estado_efectivo: string,
 *     estado_etiqueta: string,
 *     postulacion_inicio_en: string|null,
 *     postulacion_cierre_en: string|null,
 * }
 * @phpstan-type FiltrosDelPortal array{municipalidad: string|null, provincia: string|null, estado: string|null, cargo: string|null}
 * @phpstan-type DocumentoPublico array{id: int, nombre: string, tipo: string, tipo_etiqueta: string, tamano_bytes: int|null, url: string}
 * @phpstan-type AdjuntoPublico array{id: int, nombre: string, tamano_bytes: int|null, url: string}
 * @phpstan-type EtapaPublica array{etapa: string, etiqueta: string, inicio_en: string|null, fin_en: string|null}
 * @phpstan-type GrupoPublico array{grupo: string, etiqueta: string, items: list<array{id: int, descripcion: string}>}
 * @phpstan-type PuestoPublico array{id: int, cargo: string, unidad_organica: string, plazas: int, remuneracion_centimos: int, lugar_prestacion: string, duracion_contrato: string, requisitos: list<GrupoPublico>}
 * @phpstan-type ComunicadoPublico array{id: int, tipo: string, tipo_etiqueta: string, titulo: string, texto: string, publicado_en: string, documento: AdjuntoPublico|null}
 * @phpstan-type DetallePublico array{
 *     id: int,
 *     codigo: string,
 *     objeto: string,
 *     estado: string,
 *     publicada_en: string|null,
 *     postulacion_inicio_en: string|null,
 *     postulacion_cierre_en: string|null,
 *     curricular_inicio_en: string|null,
 *     municipalidad: MunicipalidadPublica,
 *     provincia: ProvinciaPublica|null,
 *     bonificaciones: array{discapacidad: bool, ffaa: bool},
 *     cronograma: list<EtapaPublica>,
 *     puestos: list<PuestoPublico>,
 *     comunicados: list<ComunicadoPublico>,
 *     documentos: list<DocumentoPublico>,
 *     tiene_resultados: bool,
 * }
 * @phpstan-type DetalleDeLaPagina array{
 *     id: int,
 *     codigo: string,
 *     objeto: string,
 *     estado_efectivo: string,
 *     estado_etiqueta: string,
 *     publicada_en: string|null,
 *     postulacion_inicio_en: string|null,
 *     postulacion_cierre_en: string|null,
 *     municipalidad: MunicipalidadPublica,
 *     provincia: ProvinciaPublica|null,
 *     bonificaciones: array{discapacidad: bool, ffaa: bool},
 *     cronograma: list<EtapaPublica>,
 *     puestos: list<PuestoPublico>,
 *     comunicados: list<ComunicadoPublico>,
 *     documentos: list<DocumentoPublico>,
 *     tiene_resultados: bool,
 * }
 */
class CatalogoDeConvocatorias
{
    public const int POR_PAGINA = 20;

    /**
     * Las ocho etapas de FR-007 con sus columnas; las publicaciones de resultados son un instante.
     *
     * @var array<string, array{0: string, 1: string, 2: string|null}>
     */
    private const array ETAPAS = [
        'difusion' => ['Difusión en Talento Perú', 'difusion_inicio_en', 'difusion_fin_en'],
        'postulacion' => ['Postulación', 'postulacion_inicio_en', 'postulacion_cierre_en'],
        'curricular' => ['Evaluación curricular', 'curricular_inicio_en', 'curricular_fin_en'],
        'resultados_curriculares' => ['Resultados de la evaluación curricular', 'resultados_curriculares_en', null],
        'reclamos' => ['Presentación de reclamos', 'reclamos_inicio_en', 'reclamos_fin_en'],
        'absolucion' => ['Absolución de reclamos', 'absolucion_inicio_en', 'absolucion_fin_en'],
        'entrevista' => ['Entrevista personal', 'entrevista_inicio_en', 'entrevista_fin_en'],
        'resultados_finales' => ['Resultados finales', 'resultados_finales_en', null],
    ];

    /** Tipos de documento que se ofrecen en el detalle; los demás solo como adjunto de un comunicado. */
    private const array DOCUMENTOS_DEL_DETALLE = [TipoDocumento::Bases, TipoDocumento::FormatoDeclaracion];

    public function __construct(private readonly MunicipalidadActual $municipalidadActual) {}

    /**
     * Todas las convocatorias que no son borrador, desde la caché o el Primary.
     *
     * @return list<ResumenPublico>
     */
    public function indice(): array
    {
        /** @var list<ResumenPublico> */
        return $this->desdeLaCache($this->clave('indice'), fn (): array => $this->leerIndice());
    }

    /**
     * Filtra, calcula el estado efectivo con `$ahora` (hora de la BD), ordena según FR-029 y
     * pagina de 20 en 20 sobre el índice. Con `$deLaMunicipalidad` (página `/{slug}`, FR-033),
     * solo las de esa municipalidad, sin que el filtro viaje en la consulta.
     *
     * @param  FiltrosDelPortal  $filtros
     * @return LengthAwarePaginator<int, TarjetaPublica>
     */
    public function listar(array $filtros, CarbonImmutable $ahora, int $pagina, ?string $deLaMunicipalidad = null): LengthAwarePaginator
    {
        $cargo = $filtros['cargo'] === null ? null : $this->paraBuscar($filtros['cargo']);

        $tarjetas = collect($this->indice())
            ->filter(fn (array $resumen): bool => $deLaMunicipalidad === null || $resumen['municipalidad']['slug'] === $deLaMunicipalidad)
            ->filter(fn (array $resumen): bool => $filtros['municipalidad'] === null || $resumen['municipalidad']['slug'] === $filtros['municipalidad'])
            ->filter(fn (array $resumen): bool => $filtros['provincia'] === null || ($resumen['provincia']['codigo'] ?? null) === $filtros['provincia'])
            ->filter(fn (array $resumen): bool => $cargo === null || collect($resumen['cargos'])->contains(fn (string $nombre): bool => str_contains($this->paraBuscar($nombre), $cargo)))
            ->map(fn (array $resumen): array => [...$resumen, 'efectivo' => $this->estadoEfectivo($resumen, $ahora)])
            ->filter(fn (array $resumen): bool => $filtros['estado'] === null || $resumen['efectivo']->value === $filtros['estado'])
            ->sort(fn (array $una, array $otra): int => $this->criterioDeOrden($una) <=> $this->criterioDeOrden($otra))
            ->values();

        $paginaActual = $tarjetas->forPage($pagina, self::POR_PAGINA)
            ->map(fn (array $resumen): array => [
                'id' => $resumen['id'],
                'codigo' => $resumen['codigo'],
                'municipalidad' => $resumen['municipalidad'],
                'provincia' => $resumen['provincia'],
                'cargos' => $resumen['cargos'],
                'estado_efectivo' => $resumen['efectivo']->value,
                'estado_etiqueta' => $resumen['efectivo']->etiqueta(),
                'postulacion_inicio_en' => $resumen['postulacion_inicio_en'],
                'postulacion_cierre_en' => $resumen['postulacion_cierre_en'],
            ])
            ->values();

        return new LengthAwarePaginator($paginaActual, $tarjetas->count(), self::POR_PAGINA, $pagina, [
            'path' => Paginator::resolveCurrentPath(),
            'query' => array_filter($filtros, fn (?string $valor): bool => $valor !== null),
        ]);
    }

    /**
     * Municipalidades y provincias que tienen convocatorias en el portal, y los estados públicos.
     * Con `$deLaMunicipalidad`, sin la lista de municipalidades y con su provincia.
     *
     * @return array{municipalidades: list<array{slug: string, razon_social: string}>, provincias: list<ProvinciaPublica>, estados: list<array{valor: string, etiqueta: string}>}
     */
    public function opciones(?string $deLaMunicipalidad = null): array
    {
        $indice = collect($this->indice())
            ->filter(fn (array $resumen): bool => $deLaMunicipalidad === null || $resumen['municipalidad']['slug'] === $deLaMunicipalidad);

        $provincias = [];

        foreach ($indice as $resumen) {
            if ($resumen['provincia'] !== null) {
                $provincias[$resumen['provincia']['codigo']] = $resumen['provincia'];
            }
        }

        return [
            'municipalidades' => $deLaMunicipalidad !== null ? [] : array_values($indice
                ->map(fn (array $resumen): array => ['slug' => $resumen['municipalidad']['slug'], 'razon_social' => $resumen['municipalidad']['razon_social']])
                ->unique('slug')
                ->sortBy('razon_social')
                ->all()),
            'provincias' => array_values(collect($provincias)->sortBy('nombre')->all()),
            'estados' => array_values(collect(EstadoConvocatoria::cases())
                ->reject(fn (EstadoConvocatoria $estado): bool => $estado === EstadoConvocatoria::Borrador)
                ->map(fn (EstadoConvocatoria $estado): array => ['valor' => $estado->value, 'etiqueta' => $estado->etiqueta()])
                ->all()),
        ];
    }

    /**
     * Datos públicos de la municipalidad de `/{slug}` (FR-033), aunque no tenga convocatorias
     * publicadas; nulo (404) si el identificador no existe. Es una búsqueda por índice único y
     * no pasa por la caché.
     *
     * @return array{slug: string, razon_social: string, logo_url: string|null, estado: string, estado_etiqueta: string, provincia: ProvinciaPublica|null}|null
     */
    public function municipalidad(string $slug): ?array
    {
        $municipalidad = Municipalidad::query()->useWritePdo()->with('provincia')->where('slug', $slug)->first();

        return $municipalidad === null ? null : [
            ...$this->municipalidadPublica($municipalidad),
            'provincia' => $this->provinciaPublica($municipalidad),
        ];
    }

    /**
     * Detalle público de la convocatoria, desde la caché o el Primary, con el estado efectivo
     * según `$ahora` (hora de la BD). Nulo (404) si no existe, es borrador o no es de la
     * municipalidad de `$slug`.
     *
     * @return DetalleDeLaPagina|null
     */
    public function detalle(string $slug, int $id, CarbonImmutable $ahora): ?array
    {
        /** @var DetallePublico|null $detalle */
        $detalle = $this->desdeLaCache($this->clave("detalle:{$id}"), fn (): ?array => $this->leerDetalle($id));

        if ($detalle === null || $detalle['municipalidad']['slug'] !== $slug) {
            return null;
        }

        $efectivo = $this->estadoEfectivo($detalle, $ahora);
        unset($detalle['estado'], $detalle['curricular_inicio_en']);

        return [...$detalle, 'estado_efectivo' => $efectivo->value, 'estado_etiqueta' => $efectivo->etiqueta()];
    }

    /**
     * Documento descargable sin caché: verificado, vigente, de una convocatoria que no es
     * borrador de la municipalidad de `$slug`, y bases, un formato o el adjunto de un comunicado.
     */
    public function documento(string $slug, int $convocatoriaId, int $documentoId): ?DocumentoConvocatoria
    {
        return $this->sinAislamiento(function () use ($slug, $convocatoriaId, $documentoId): ?DocumentoConvocatoria {
            $convocatoria = Convocatoria::query()
                ->whereKey($convocatoriaId)
                ->where('estado', '<>', EstadoConvocatoria::Borrador)
                ->whereHas('municipalidad', fn ($consulta) => $consulta->where('slug', $slug))
                ->first(['id']);

            if ($convocatoria === null) {
                return null;
            }

            $documento = DocumentoConvocatoria::query()
                ->whereKey($documentoId)
                ->where('convocatoria_id', $convocatoria->id)
                ->where('estado', EstadoDocumento::Verificado)
                ->whereNull('reemplazado_en')
                ->first();

            if ($documento === null) {
                return null;
            }

            $publicadoEnUnComunicado = Comunicado::query()
                ->where('convocatoria_id', $convocatoria->id)
                ->where('documento_id', $documento->id)
                ->exists();

            return in_array($documento->tipo, self::DOCUMENTOS_DEL_DETALLE, true) || $publicadoEnUnComunicado ? $documento : null;
        });
    }

    /**
     * Borra el índice en caché. Si la caché no responde, se reporta y el vencimiento acota el
     * dato viejo.
     */
    public function olvidarIndice(): void
    {
        $this->olvidar($this->clave('indice'));
    }

    public function olvidarDetalle(int $id): void
    {
        $this->olvidar($this->clave("detalle:{$id}"));
    }

    /**
     * Programa el borrado del índice y del detalle para después del commit (FR-034). Un borrador
     * no está en el portal: sus cambios no borran nada, salvo al publicarlo (`$siempre`).
     */
    public function invalidarConvocatoria(Convocatoria $convocatoria, bool $siempre = false): void
    {
        if (! $siempre && $convocatoria->estado === EstadoConvocatoria::Borrador) {
            return;
        }

        $id = $convocatoria->id;

        DB::afterCommit(function () use ($id): void {
            $this->olvidarIndice();
            $this->olvidarDetalle($id);
        });
    }

    /**
     * Después del commit de un cambio de la municipalidad (estado, razón social, logo o
     * identificador corto), borra el índice y el detalle de cada una de sus convocatorias.
     */
    public function invalidarMunicipalidad(Municipalidad $municipalidad): void
    {
        $tenantId = $municipalidad->id;

        DB::afterCommit(function () use ($tenantId): void {
            $this->olvidarIndice();

            $ids = $this->sinAislamiento(fn (): array => Convocatoria::query()
                ->useWritePdo()
                ->where('tenant_id', $tenantId)
                ->where('estado', '<>', EstadoConvocatoria::Borrador)
                ->pluck('id')
                ->all());

            foreach ($ids as $id) {
                $this->olvidarDetalle((int) $id);
            }
        });
    }

    /**
     * Sin interruptor, lee directo. Con él, la caché primero; un valor nulo (borrador o
     * inexistente) no se guarda. Lo guardado es lo que devolvió `$leer`: quien llama conoce su
     * forma.
     *
     * @param  Closure(): (array<mixed>|null)  $leer
     * @return array<mixed>|null
     */
    private function desdeLaCache(string $clave, Closure $leer): ?array
    {
        if (! config('municas.cache_convocatorias')) {
            return $leer();
        }

        try {
            $enCache = Cache::get($clave);
        } catch (Throwable $falla) {
            report($falla);

            return $leer();
        }

        if (is_array($enCache)) {
            return $enCache;
        }

        $valor = $leer();

        if ($valor === null) {
            return null;
        }

        try {
            Cache::put($clave, $valor, (int) config('municas.cache_convocatorias_segundos'));
        } catch (Throwable $falla) {
            report($falla);
        }

        return $valor;
    }

    private function olvidar(string $clave): void
    {
        try {
            Cache::forget($clave);
        } catch (Throwable $falla) {
            report($falla);
        }
    }

    /**
     * Una clave por versión desplegada (nombre de su carpeta), como el catálogo de planes (R-53).
     */
    private function clave(string $sufijo): string
    {
        return 'portal-convocatorias:'.basename(base_path()).':'.$sufijo;
    }

    /**
     * @return list<ResumenPublico>
     */
    private function leerIndice(): array
    {
        return $this->sinAislamiento(fn (): array => array_values(Convocatoria::query()
            ->useWritePdo()
            ->where('estado', '<>', EstadoConvocatoria::Borrador)
            ->with(['municipalidad.provincia', 'puestos:id,convocatoria_id,cargo,orden'])
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'codigo', 'estado', 'publicada_en', 'postulacion_inicio_en', 'postulacion_cierre_en', 'curricular_inicio_en'])
            ->map(fn (Convocatoria $convocatoria): array => [
                ...$this->fechasDeEstado($convocatoria),
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'cargos' => array_values($convocatoria->puestos->map(fn (Puesto $puesto): string => $puesto->cargo)->all()),
                'municipalidad' => $this->municipalidadPublica($convocatoria->municipalidad),
                'provincia' => $this->provinciaPublica($convocatoria->municipalidad),
            ])
            ->all()));
    }

    /**
     * @return DetallePublico|null
     */
    private function leerDetalle(int $id): ?array
    {
        return $this->sinAislamiento(function () use ($id): ?array {
            $convocatoria = Convocatoria::query()
                ->useWritePdo()
                ->whereKey($id)
                ->where('estado', '<>', EstadoConvocatoria::Borrador)
                ->with(['municipalidad.provincia', 'puestos.requisitos', 'comunicados', 'documentos'])
                ->first();

            if ($convocatoria === null) {
                return null;
            }

            $slug = $convocatoria->municipalidad->slug;
            $verificados = $convocatoria->documentos
                ->filter(fn (DocumentoConvocatoria $documento): bool => $documento->estaVigente())
                ->keyBy('id');

            return [
                ...$this->fechasDeEstado($convocatoria),
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'objeto' => $convocatoria->objeto,
                'municipalidad' => $this->municipalidadPublica($convocatoria->municipalidad),
                'provincia' => $this->provinciaPublica($convocatoria->municipalidad),
                'bonificaciones' => [
                    'discapacidad' => $convocatoria->bonificacion_discapacidad,
                    'ffaa' => $convocatoria->bonificacion_ffaa,
                ],
                'cronograma' => $this->cronograma($convocatoria),
                'puestos' => array_values($convocatoria->puestos->map(fn (Puesto $puesto): array => [
                    'id' => $puesto->id,
                    'cargo' => $puesto->cargo,
                    'unidad_organica' => $puesto->unidad_organica,
                    'plazas' => $puesto->plazas,
                    'remuneracion_centimos' => $puesto->remuneracion_centimos,
                    'lugar_prestacion' => $puesto->lugar_prestacion,
                    'duracion_contrato' => $puesto->duracion_contrato,
                    'requisitos' => $this->requisitosAgrupados($puesto),
                ])->all()),
                'comunicados' => array_values($convocatoria->comunicados->map(function (Comunicado $comunicado) use ($verificados, $slug, $convocatoria): array {
                    $adjunto = $comunicado->documento_id === null ? null : $verificados->get($comunicado->documento_id);

                    return [
                        'id' => $comunicado->id,
                        'tipo' => $comunicado->tipo->value,
                        'tipo_etiqueta' => $comunicado->tipo->etiqueta(),
                        'titulo' => $comunicado->titulo,
                        'texto' => $comunicado->texto,
                        'publicado_en' => $comunicado->publicado_en->toIso8601String(),
                        'documento' => $adjunto === null ? null : [
                            'id' => $adjunto->id,
                            'nombre' => $adjunto->nombre,
                            'tamano_bytes' => $adjunto->tamano_bytes,
                            'url' => $this->urlDeDescarga($slug, $convocatoria->id, $adjunto->id),
                        ],
                    ];
                })->all()),
                'tiene_resultados' => $convocatoria->publicaciones()->exists(),
                'documentos' => array_values($verificados
                    ->filter(fn (DocumentoConvocatoria $documento): bool => in_array($documento->tipo, self::DOCUMENTOS_DEL_DETALLE, true))
                    ->sortBy(fn (DocumentoConvocatoria $documento): array => [$documento->tipo === TipoDocumento::Bases ? 0 : 1, $documento->id])
                    ->map(fn (DocumentoConvocatoria $documento): array => [
                        'id' => $documento->id,
                        'nombre' => $documento->nombre,
                        'tipo' => $documento->tipo->value,
                        'tipo_etiqueta' => $documento->tipo->etiqueta(),
                        'tamano_bytes' => $documento->tamano_bytes,
                        'url' => $this->urlDeDescarga($slug, $convocatoria->id, $documento->id),
                    ])
                    ->all()),
            ];
        });
    }

    /**
     * Estado guardado y fechas que usa el estado efectivo, en UTC ISO 8601.
     *
     * @return array{estado: string, publicada_en: string|null, postulacion_inicio_en: string|null, postulacion_cierre_en: string|null, curricular_inicio_en: string|null}
     */
    private function fechasDeEstado(Convocatoria $convocatoria): array
    {
        return [
            'estado' => $convocatoria->estado->value,
            'publicada_en' => $convocatoria->publicada_en?->toIso8601String(),
            'postulacion_inicio_en' => $convocatoria->postulacion_inicio_en?->toIso8601String(),
            'postulacion_cierre_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
            'curricular_inicio_en' => $convocatoria->curricular_inicio_en?->toIso8601String(),
        ];
    }

    /**
     * Estado que se muestra (R-64), desde el estado guardado y las fechas en caché.
     *
     * @param  array{estado: string, postulacion_inicio_en: string|null, postulacion_cierre_en: string|null, curricular_inicio_en: string|null}  $datos
     */
    private function estadoEfectivo(array $datos, CarbonImmutable $ahora): EstadoConvocatoria
    {
        $instante = fn (?string $iso): ?CarbonImmutable => $iso === null ? null : CarbonImmutable::parse($iso);

        return EstadoEfectivo::de([
            'estado' => EstadoConvocatoria::from($datos['estado']),
            'postulacion_inicio_en' => $instante($datos['postulacion_inicio_en']),
            'postulacion_cierre_en' => $instante($datos['postulacion_cierre_en']),
            'curricular_inicio_en' => $instante($datos['curricular_inicio_en']),
        ], $ahora);
    }

    /**
     * FR-029: en postulación por cierre más próximo; luego publicadas por inicio más próximo;
     * luego el resto por fecha de publicación, de la más reciente a la más antigua.
     *
     * @param  array{id: int, efectivo: EstadoConvocatoria, publicada_en: string|null, postulacion_inicio_en: string|null, postulacion_cierre_en: string|null}  $resumen
     * @return array{0: int, 1: float, 2: int}
     */
    private function criterioDeOrden(array $resumen): array
    {
        $segundos = fn (?string $iso): float => $iso === null ? PHP_FLOAT_MAX : (float) CarbonImmutable::parse($iso)->getTimestamp();

        return match ($resumen['efectivo']) {
            EstadoConvocatoria::EnPostulacion => [0, $segundos($resumen['postulacion_cierre_en']), $resumen['id']],
            EstadoConvocatoria::Publicada => [1, $segundos($resumen['postulacion_inicio_en']), $resumen['id']],
            default => [2, -$segundos($resumen['publicada_en']), -$resumen['id']],
        };
    }

    /**
     * @return list<EtapaPublica>
     */
    private function cronograma(Convocatoria $convocatoria): array
    {
        $etapas = [];

        foreach (self::ETAPAS as $etapa => [$etiqueta, $inicio, $fin]) {
            $etapas[] = [
                'etapa' => $etapa,
                'etiqueta' => $etiqueta,
                'inicio_en' => $this->iso($convocatoria->getAttribute($inicio)),
                'fin_en' => $fin === null ? null : $this->iso($convocatoria->getAttribute($fin)),
            ];
        }

        return $etapas;
    }

    /**
     * Requisitos del puesto en el orden de los grupos de FR-003, sin grupos vacíos.
     *
     * @return list<GrupoPublico>
     */
    private function requisitosAgrupados(Puesto $puesto): array
    {
        $grupos = [];

        foreach (GrupoRequisito::cases() as $grupo) {
            $items = array_values($puesto->requisitos
                ->filter(fn (Requisito $requisito): bool => $requisito->grupo === $grupo)
                ->map(fn (Requisito $requisito): array => ['id' => $requisito->id, 'descripcion' => $requisito->descripcion])
                ->all());

            if ($items !== []) {
                $grupos[] = ['grupo' => $grupo->value, 'etiqueta' => $grupo->etiqueta(), 'items' => $items];
            }
        }

        return $grupos;
    }

    /**
     * @return MunicipalidadPublica
     */
    private function municipalidadPublica(Municipalidad $municipalidad): array
    {
        return [
            'slug' => $municipalidad->slug,
            'razon_social' => $municipalidad->razon_social,
            'logo_url' => $municipalidad->logo_ruta === null
                ? null
                : Storage::disk(config()->string('filesystems.default'))->url($municipalidad->logo_ruta),
            'estado' => $municipalidad->estado->value,
            'estado_etiqueta' => $municipalidad->estado->etiqueta(),
        ];
    }

    /**
     * Provincia del catálogo del INEI; nula si el ubigeo es anterior al catálogo (R-62).
     *
     * @return ProvinciaPublica|null
     */
    private function provinciaPublica(Municipalidad $municipalidad): ?array
    {
        $provincia = $municipalidad->provincia;

        return $provincia === null ? null : ['codigo' => $provincia->codigo, 'nombre' => $provincia->nombre];
    }

    private function urlDeDescarga(string $slug, int $convocatoriaId, int $documentoId): string
    {
        return route('portal.documentos.show', [$slug, $convocatoriaId, $documentoId], false);
    }

    private function iso(mixed $instante): ?string
    {
        return $instante instanceof CarbonImmutable ? $instante->toIso8601String() : null;
    }

    /**
     * Minúsculas y sin tildes: «TÉCNICO» encuentra «Técnico».
     */
    private function paraBuscar(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }

    /**
     * @template TResultado
     *
     * @param  Closure(): TResultado  $lectura
     * @return TResultado
     */
    private function sinAislamiento(Closure $lectura): mixed
    {
        return $this->municipalidadActual->sinAislamiento($lectura);
    }
}
