<?php

namespace App\Services;

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Contracts\PostulacionesDelPeriodo;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoPostulacion;
use App\Enums\EstadoReclamo;
use App\Enums\EstadoSustento;
use App\Enums\EtapaDeResultados;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Models\VersionPostulacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lector de las postulaciones de un postulante entre municipalidades (ADR-10, R-91): el único
 * llamador nuevo de `sinAislamiento()` de la feature 005. Todo lo que devuelve de un postulante
 * (`listar`, `estadoEn`, `municipalidadDe`, `existe`) filtra por su `postulante_id` y se lee del Primary. La única
 * consulta sin ese filtro es `contar()`, un `COUNT` que no devuelve filas ni datos personales.
 */
class PostulacionesDelPostulante implements PostulacionesAbiertasDelPostulante, PostulacionesDelPeriodo
{
    public function __construct(
        private readonly MunicipalidadActual $municipalidadActual,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * Todas las postulaciones del postulante (FR-027): primero las de convocatorias que aún no
     * cierran, con el cierre más próximo arriba, y después las cerradas, de la más reciente a la
     * más antigua. La hora de la BD aquí solo ordena y muestra (R-64).
     *
     * @return list<ResumenDePostulacion>
     */
    public function listar(Postulante $postulante): array
    {
        $ahora = $this->reloj->ahora();

        return $this->municipalidadActual->sinAislamiento(function () use ($postulante, $ahora): array {
            $postulaciones = Postulacion::query()
                ->useWritePdo()
                ->delPostulante($postulante)
                ->with([
                    'municipalidad:id,slug,razon_social,estado',
                    'convocatoria:id,tenant_id,codigo,estado,postulacion_inicio_en,postulacion_cierre_en,curricular_inicio_en',
                    'puesto:id,tenant_id,cargo',
                    'puestoVigente:id,tenant_id,cargo',
                    'versionVigente' => fn (BelongsTo $version) => $version
                        ->select(['id', 'tenant_id', 'numero', 'constancia_clave'])
                        ->withCount(['sustentos as rechazados_count' => fn (Builder $sustentos) => $sustentos->where('estado', EstadoSustento::Rechazado)]),
                ])
                ->withCount(['sustentosVinculados as rechazados_count' => fn (Builder $sustentos) => $sustentos->where('estado', EstadoSustento::Rechazado)])
                ->get(['id', 'tenant_id', 'convocatoria_id', 'puesto_id', 'puesto_vigente_id', 'version_vigente_id', 'codigo', 'estado', 'revision', 'revision_enviada', 'ultimo_envio_en']);

            $resultados = $this->resultados(array_values($postulaciones->modelKeys()), $ahora);

            return array_values($postulaciones
                ->sortBy(function (Postulacion $postulacion) use ($ahora): array {
                    $cierre = $postulacion->convocatoria->postulacion_cierre_en;
                    $marca = (int) $cierre?->getTimestamp();
                    $cerrada = $cierre === null || $cierre->lessThanOrEqualTo($ahora);

                    return [$cerrada ? 1 : 0, $cerrada ? -$marca : $marca, $postulacion->id];
                })
                ->map(fn (Postulacion $postulacion): ResumenDePostulacion => $this->resumen($postulacion, $ahora, $resultados[$postulacion->id] ?? null))
                ->all());
        });
    }

    /**
     * Estado de la postulación del postulante en esa convocatoria, o nulo si no tiene. El portal
     * no fija la municipalidad (R-70), así que una consulta directa fallaría cerrada (R-91).
     */
    public function estadoEn(int $convocatoriaId, Postulante $postulante): ?EstadoPostulacion
    {
        return $this->municipalidadActual->sinAislamiento(fn (): ?EstadoPostulacion => Postulacion::query()
            ->useWritePdo()
            ->delPostulante($postulante)
            ->where('convocatoria_id', $convocatoriaId)
            ->first(['id', 'estado'])
            ?->estado);
    }

    /**
     * Identificador corto de la municipalidad de esa convocatoria si el postulante tiene ahí una
     * postulación, o nulo. Con él se arma el regreso al asistente desde el perfil, cuyas rutas no
     * fijan la municipalidad (T450).
     */
    public function municipalidadDe(int $convocatoriaId, Postulante $postulante): ?string
    {
        return $this->municipalidadActual->sinAislamiento(fn (): ?string => Postulacion::query()
            ->useWritePdo()
            ->delPostulante($postulante)
            ->where('convocatoria_id', $convocatoriaId)
            ->with('municipalidad:id,slug')
            ->first(['id', 'tenant_id'])
            ?->municipalidad->slug);
    }

    /**
     * Tiene una postulación enviada en una convocatoria aún abierta (FR-010c de la 001): sin
     * cancelar ni terminar y con el cierre en el futuro según la hora de la BD, comparada dentro
     * de la propia consulta (Principio II).
     */
    public function existe(Postulante $postulante): bool
    {
        return $this->municipalidadActual->sinAislamiento(fn (): bool => Postulacion::query()
            ->useWritePdo()
            ->delPostulante($postulante)
            ->where('estado', EstadoPostulacion::Enviada)
            ->whereHas('convocatoria', fn (Builder $convocatoria) => $convocatoria
                ->whereIn('estado', [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion])
                ->where('postulacion_cierre_en', '>', $this->reloj->expresionAhora()))
            ->exists());
    }

    /**
     * Postulaciones enviadas cuyo primer envío cae en [desde, hasta) (FR-036 de la 001): una
     * corrección no la mueve de mes y una retirada deja de contar. Es un agregado de plataforma,
     * que puede leer de la réplica (Regla 6).
     */
    public function contar(CarbonImmutable $desde, CarbonImmutable $hasta): int
    {
        return $this->municipalidadActual->sinAislamiento(fn (): int => Postulacion::query()
            ->where('estado', EstadoPostulacion::Enviada)
            ->where('primer_envio_en', '>=', $desde->utc()->format('Y-m-d H:i:s.u'))
            ->where('primer_envio_en', '<', $hasta->utc()->format('Y-m-d H:i:s.u'))
            ->count());
    }

    /**
     * El puesto es el de la versión vigente y, si nunca se envió, el del borrador. Los rechazados
     * son los de la versión vigente (lo que se evalúa) o, sin versión, los del borrador (R-87).
     */
    private function resumen(Postulacion $postulacion, CarbonImmutable $ahora, ?ResultadoDeLaUltimaEtapa $resultado): ResumenDePostulacion
    {
        $version = $postulacion->versionVigente;

        return new ResumenDePostulacion(
            codigo: $postulacion->codigoVisible(),
            slug: $postulacion->municipalidad->slug,
            razonSocial: $postulacion->municipalidad->razon_social,
            estadoDeLaMunicipalidad: $postulacion->municipalidad->estado,
            convocatoriaId: $postulacion->convocatoria->id,
            convocatoriaCodigo: $postulacion->convocatoria->codigo,
            estadoEfectivo: EstadoEfectivo::de($postulacion->convocatoria, $ahora),
            cierreEn: $postulacion->convocatoria->postulacion_cierre_en,
            puesto: ($postulacion->puestoVigente ?? $postulacion->puesto)->cargo,
            estado: $postulacion->estado,
            cambiosSinEnviar: $postulacion->tieneCambiosSinEnviar(),
            ultimoEnvioEn: $postulacion->ultimo_envio_en,
            numeroVigente: $version?->numero,
            constanciaLista: $version instanceof VersionPostulacion && $version->constancia_clave !== null,
            sustentosRechazados: (int) ($version ?? $postulacion)->getAttribute('rechazados_count'),
            resultado: $resultado,
        );
    }

    /**
     * Resultado de la última etapa publicada de cada postulación (R-111): solo lo congelado en
     * `resultados_publicados` y `publicaciones`, nunca las tablas de evaluación, así que no filtra
     * nada que el comité aún no publicó. «Última» es la etapa más avanzada y, dentro de ella, la
     * publicación de mayor número.
     *
     * @param  list<int|string>  $postulacionIds
     * @return array<int, ResultadoDeLaUltimaEtapa>
     */
    private function resultados(array $postulacionIds, CarbonImmutable $ahora): array
    {
        if ($postulacionIds === []) {
            return [];
        }

        $reclamosPendientes = array_flip(Reclamo::query()
            ->useWritePdo()
            ->whereIn('postulacion_id', $postulacionIds)
            ->where('estado', EstadoReclamo::Presentado)
            ->pluck('postulacion_id')
            ->all());
        $orden = array_flip(array_map(fn (EtapaDeResultados $etapa): string => $etapa->value, EtapaDeResultados::cases()));
        $ultimos = [];

        $filas = ResultadoPublicado::query()
            ->useWritePdo()
            ->whereIn('postulacion_id', $postulacionIds)
            ->with('publicacion:id,etapa,numero,reclamos_inicio_en,reclamos_fin_en')
            ->get(['id', 'tenant_id', 'publicacion_id', 'postulacion_id', 'resultado', 'puede_reclamar']);

        foreach ($filas as $fila) {
            $actual = $ultimos[$fila->postulacion_id] ?? null;
            $publicacion = $fila->publicacion;
            $clave = [$orden[$publicacion->etapa->value], $publicacion->numero];

            if ($actual === null || $clave > $actual['clave']) {
                $ultimos[$fila->postulacion_id] = ['clave' => $clave, 'fila' => $fila];
            }
        }

        return array_map(function (array $ultimo) use ($ahora, $reclamosPendientes): ResultadoDeLaUltimaEtapa {
            $fila = $ultimo['fila'];
            $publicacion = $fila->publicacion;
            $inicio = $publicacion->reclamos_inicio_en;
            $fin = $publicacion->reclamos_fin_en;

            return new ResultadoDeLaUltimaEtapa(
                etapa: $publicacion->etapa,
                resultado: $fila->resultado,
                plazoAbierto: $fila->puede_reclamar && $inicio !== null && $fin !== null && $inicio <= $ahora && $ahora < $fin,
                plazoFinEn: $fin,
                reclamoPendiente: isset($reclamosPendientes[$fila->postulacion_id]),
            );
        }, $ultimos);
    }
}
