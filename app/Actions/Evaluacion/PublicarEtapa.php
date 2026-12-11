<?php

namespace App\Actions\Evaluacion;

use App\Enums\CondicionFinal;
use App\Enums\EstadoReclamo;
use App\Enums\EtapaDeResultados;
use App\Jobs\AvisarResultadosPublicados;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Models\User;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publica los resultados de una etapa (FR-024, FR-025, FR-029, FR-032, R-106): la curricular y los
 * finales. Dentro del candado de `procesos_seleccion` comprueba que la etapa esté completa (en los
 * finales, la entrevista de todas las aptas y la curricular sin reclamos por resolver), que el
 * acta sea la vigente con su escaneo firmado ya verificado y el plazo de reclamos: el del
 * cronograma en la primera curricular y el que ingresa RRHH, con inicio posterior a la hora de la
 * BD, en las demás. Inserta la publicación con la hora de la BD y una fila congelada por
 * postulación, armada desde la misma instantánea del acta; corregir una marca después no cambia
 * lo publicado. Pedirla otra vez con la misma acta devuelve la publicación existente.
 *
 * Una nueva publicación (tras reclamos fundados y correcciones) conserva las anteriores como
 * historial, lleva el número siguiente, exige que no queden reclamos `presentado` de la etapa y
 * deja reclamar solo a quienes cambiaron respecto de la vigente; si nadie cambió, el plazo es
 * opcional.
 */
class PublicarEtapa
{
    /** Filas de `resultados_publicados` por `INSERT`. */
    private const int LOTE = 500;

    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly ResultadosDeEtapa $resultados,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * @param  CarbonImmutable|null  $reclamosInicio  inicio del plazo ingresado por RRHH, en UTC (los finales y las nuevas publicaciones)
     * @param  CarbonImmutable|null  $reclamosFin  fin del plazo (el minuto siguiente al último incluido), en UTC
     *
     * @throws ValidationException con el motivo en `etapa`, `bloqueo`, `acta`, `plazo`, `reclamos_inicio` o `reclamos_fin`
     */
    public function ejecutar(Convocatoria $convocatoria, EtapaDeResultados $etapa, ?Acta $acta, User $actor, ?CarbonImmutable $reclamosInicio = null, ?CarbonImmutable $reclamosFin = null): Publicacion
    {
        if ($etapa === EtapaDeResultados::Entrevista) {
            throw ValidationException::withMessages(['etapa' => 'Esta etapa todavía no se puede publicar.']);
        }

        return DB::transaction(function () use ($convocatoria, $etapa, $acta, $actor, $reclamosInicio, $reclamosFin): Publicacion {
            $this->guarda->bloquear($convocatoria);

            $publicadas = Publicacion::query()
                ->where('convocatoria_id', $convocatoria->id)
                ->where('etapa', $etapa)
                ->orderBy('numero')
                ->useWritePdo()
                ->get();
            $anterior = $publicadas->last();

            $existente = $this->publicacionExistente($convocatoria, $etapa, $acta, $publicadas);

            if ($existente !== null) {
                return $existente;
            }

            $avance = $this->resultados->completa($convocatoria, $etapa);

            if (! $avance->completa()) {
                throw ValidationException::withMessages(['etapa' => $avance->total === 0
                    ? ($etapa === EtapaDeResultados::Finales ? GenerarActa::SIN_APTAS : 'No hay postulaciones enviadas que publicar.')
                    : $avance->mensajeDeFaltantes()]);
            }

            if ($etapa === EtapaDeResultados::Finales && $anterior === null) {
                $this->guarda->comprobarBloqueoDeEntrevista($convocatoria);
            }

            if ($anterior !== null) {
                $this->comprobarSinReclamosPorResolver($convocatoria, $etapa);
            }

            $acta = $this->actaListaParaPublicar($convocatoria, $etapa, $acta);
            $filas = $this->filasDeResultados($convocatoria, $acta, $etapa, $anterior);
            $hayCambios = $anterior === null || in_array(true, array_column($filas, 'puede_reclamar'), true);
            [$inicio, $fin] = $this->plazoDeReclamos($convocatoria, $etapa, $anterior !== null, $hayCambios, $reclamosInicio, $reclamosFin);

            $id = Publicacion::query()->insertGetId([
                'tenant_id' => $convocatoria->tenant_id,
                'convocatoria_id' => $convocatoria->id,
                'etapa' => $etapa->value,
                'numero' => ((int) $publicadas->max('numero')) + 1,
                'acta_id' => $acta->id,
                'publicada_por' => $actor->id,
                'publicada_en' => $this->reloj->expresionAhora(),
                'reclamos_inicio_en' => $inicio?->format('Y-m-d H:i:s.u'),
                'reclamos_fin_en' => $fin?->format('Y-m-d H:i:s.u'),
                'created_at' => $this->reloj->expresionAhora(),
            ]);

            foreach (array_chunk($filas, self::LOTE) as $lote) {
                ResultadoPublicado::query()->insert(array_map(fn (array $fila): array => [...$fila, 'publicacion_id' => $id], $lote));
            }

            $publicacion = Publicacion::query()->useWritePdo()->findOrFail($id);

            $this->auditor->registrar('etapa.publicada', $publicacion, [
                'etapa' => $etapa->value,
                'numero' => $publicacion->numero,
                'acta_id' => $acta->id,
                'con_cambios' => $hayCambios,
                'reclamos_inicio_en' => $publicacion->reclamos_inicio_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'reclamos_fin_en' => $publicacion->reclamos_fin_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            ]);

            AvisarResultadosPublicados::dispatch($convocatoria->tenant_id, $id);

            $this->catalogo->invalidarConvocatoria($convocatoria);

            return $publicacion;
        });
    }

    /**
     * El plazo de reclamos en UTC. La primera publicación de la curricular copia el del
     * cronograma; los finales, las nuevas publicaciones y toda publicación con cambios usan el que
     * ingresa RRHH, que debe empezar después de este momento (hora de la BD) y terminar después de
     * empezar. En una nueva publicación en la que nadie cambió el plazo es opcional: sin él, la
     * publicación queda sin plazo.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     *
     * @throws ValidationException
     */
    private function plazoDeReclamos(Convocatoria $convocatoria, EtapaDeResultados $etapa, bool $esNueva, bool $hayCambios, ?CarbonImmutable $inicio, ?CarbonImmutable $fin): array
    {
        $ahora = $this->reloj->ahora();

        if ($etapa === EtapaDeResultados::Curricular && ! $esNueva) {
            $cronograma = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();

            if ($cronograma->reclamos_inicio_en === null || $cronograma->reclamos_fin_en === null || $cronograma->reclamos_inicio_en <= $ahora) {
                throw ValidationException::withMessages(['plazo' => 'Primero mueve las fechas de reclamos en el cronograma.']);
            }

            return [$cronograma->reclamos_inicio_en, $cronograma->reclamos_fin_en];
        }

        if (! $hayCambios && $inicio === null && $fin === null) {
            return [null, null];
        }

        if ($inicio === null) {
            throw ValidationException::withMessages(['reclamos_inicio' => 'Indica cuándo empieza el plazo de reclamos.']);
        }

        if ($fin === null) {
            throw ValidationException::withMessages(['reclamos_fin' => 'Indica cuándo termina el plazo de reclamos.']);
        }

        if ($inicio <= $ahora) {
            throw ValidationException::withMessages(['reclamos_inicio' => 'El plazo de reclamos debe empezar después de este momento.']);
        }

        if ($fin <= $inicio) {
            throw ValidationException::withMessages(['reclamos_fin' => 'El plazo de reclamos debe terminar después de empezar.']);
        }

        return [$inicio, $fin];
    }

    /**
     * La publicación de esa misma acta (reintento), o nulo si es la primera publicación o una
     * nueva con el acta vigente. Con otra acta que no es la vigente se rechaza: una nueva
     * publicación necesita el acta generada después de las correcciones.
     *
     * @param  Collection<int, Publicacion>  $publicadas
     *
     * @throws ValidationException con el motivo en `etapa`
     */
    private function publicacionExistente(Convocatoria $convocatoria, EtapaDeResultados $etapa, ?Acta $acta, Collection $publicadas): ?Publicacion
    {
        if ($publicadas->isEmpty()) {
            return null;
        }

        $deEstaActa = $acta === null ? null : $publicadas->firstWhere('acta_id', $acta->id);

        if ($deEstaActa !== null) {
            return $deEstaActa;
        }

        if ($acta === null || $this->resultados->actaVigente($convocatoria, $etapa)?->id !== $acta->id) {
            throw ValidationException::withMessages(['etapa' => 'Esta etapa ya se publicó. Para publicarla de nuevo genera el acta con las correcciones, sube su escaneo y publica esa acta.']);
        }

        return null;
    }

    /**
     * Una nueva publicación no se hace con reclamos de la anterior sin resolver (R-106).
     *
     * @throws ValidationException con el motivo en `etapa`
     */
    private function comprobarSinReclamosPorResolver(Convocatoria $convocatoria, EtapaDeResultados $etapa): void
    {
        $sinResolver = Reclamo::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoReclamo::Presentado)
            ->whereHas('publicacion', fn ($consulta) => $consulta->where('etapa', $etapa))
            ->useWritePdo()
            ->count();

        if ($sinResolver > 0) {
            $nombre = $etapa->deLaEtapa();

            throw ValidationException::withMessages(['etapa' => $sinResolver === 1
                ? "Hay 1 reclamo sin resolver {$nombre}: resuélvelo antes de publicar de nuevo."
                : "Hay {$sinResolver} reclamos sin resolver {$nombre}: resuélvelos antes de publicar de nuevo."]);
        }
    }

    /**
     * El acta es la vigente de la etapa y su escaneo está verificado.
     *
     * @throws ValidationException con el motivo en `acta`
     */
    private function actaListaParaPublicar(Convocatoria $convocatoria, EtapaDeResultados $etapa, ?Acta $acta): Acta
    {
        if ($acta === null) {
            throw ValidationException::withMessages(['acta' => 'Falta el acta firmada: genera el acta, fírmala y sube el escaneo.']);
        }

        if ($this->resultados->actaVigente($convocatoria, $etapa)?->id !== $acta->id) {
            throw ValidationException::withMessages(['acta' => ConfirmarEscaneoDeActa::ACTA_NO_VIGENTE]);
        }

        $escaneo = $acta->escaneo()->useWritePdo()->first();

        if ($escaneo === null || ! $escaneo->estaVigente()) {
            throw ValidationException::withMessages(['acta' => 'Falta el acta firmada: falta subir el escaneo y esperar su verificación.']);
        }

        return $acta;
    }

    /**
     * Una fila por postulación desde la instantánea congelada del acta: lo público en columnas y
     * `publico`; lo privado (observaciones, decisión de bonificaciones) en `detalle`. En la
     * primera publicación pueden reclamar todas (en los finales, menos las no aptas); en una nueva,
     * solo aquellas cuyo resultado cambió respecto de la publicación vigente (R-106).
     *
     * @return list<array<string, mixed>>
     */
    private function filasDeResultados(Convocatoria $convocatoria, Acta $acta, EtapaDeResultados $etapa, ?Publicacion $anterior): array
    {
        $finales = $etapa === EtapaDeResultados::Finales;
        $previas = $anterior === null
            ? collect()
            : ResultadoPublicado::query()->where('publicacion_id', $anterior->id)->useWritePdo()->get()->keyBy('postulacion_id');
        $filas = [];

        foreach ((array) $acta->resultados['puestos'] as $puesto) {
            foreach (array_values((array) $puesto['resultados']) as $indice => $resultado) {
                $publico = $finales ? $this->publicoDeFinales($resultado) : [];
                $detalle = $finales
                    ? ['justificacion_desempate' => $resultado['justificacion_desempate']]
                    : ['requisitos' => $resultado['requisitos'], 'bonificaciones' => $resultado['bonificaciones']];
                $ordenDeMerito = $finales ? $resultado['orden_merito'] : null;

                $puedeReclamar = $previas->isEmpty()
                    ? ! $finales || $resultado['resultado'] !== CondicionFinal::NoApto->value
                    : $this->cambio($previas->get($resultado['postulacion_id']), $resultado, $ordenDeMerito, $publico, $detalle);

                $filas[] = [
                    'tenant_id' => $convocatoria->tenant_id,
                    'postulacion_id' => $resultado['postulacion_id'],
                    'puesto_id' => $puesto['id'],
                    'posicion' => $indice + 1,
                    'codigo' => $resultado['codigo'],
                    'nombres' => $resultado['nombres'],
                    'dni_parcial' => $resultado['dni_parcial'],
                    'resultado' => $resultado['resultado'],
                    'orden_merito' => $ordenDeMerito,
                    'publico' => json_encode($finales ? $publico : (object) [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    'puede_reclamar' => $puedeReclamar,
                    'created_at' => $this->reloj->expresionAhora(),
                ];
            }
        }

        return $filas;
    }

    /**
     * Si la parte pública o el detalle de la postulación cambió respecto de la publicación
     * anterior; quien no estaba en ella cuenta como cambio.
     *
     * @param  array<string, mixed>  $resultado
     * @param  array<string, mixed>  $publico
     * @param  array<string, mixed>  $detalle
     */
    private function cambio(?ResultadoPublicado $previa, array $resultado, ?int $ordenDeMerito, array $publico, array $detalle): bool
    {
        if ($previa === null) {
            return true;
        }

        $antes = ['resultado' => $previa->resultado, 'orden' => $previa->orden_merito, 'publico' => $previa->publico, 'detalle' => $previa->detalle ?? []];
        $ahora = ['resultado' => $resultado['resultado'], 'orden' => $ordenDeMerito, 'publico' => $publico, 'detalle' => $detalle];

        return $this->canonico($antes) !== $this->canonico($ahora);
    }

    /**
     * Serialización estable (claves ordenadas) para comparar JSON que MySQL no devuelve en el
     * mismo orden.
     *
     * @param  array<array-key, mixed>  $valor
     */
    private function canonico(array $valor): string
    {
        // Ida y vuelta por JSON: un objeto vacío y una lista vacía deben compararse igual en ambos lados.
        $valor = (array) json_decode((string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $ordenar = function (mixed $elemento) use (&$ordenar): mixed {
            if (! is_array($elemento)) {
                return $elemento;
            }

            $elemento = array_map($ordenar, $elemento);

            if (! array_is_list($elemento)) {
                ksort($elemento, SORT_STRING);
            }

            return $elemento;
        };

        return (string) json_encode($ordenar($valor), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Lo que ve cualquiera de un resultado final, en centésimas: nunca la justificación del
     * desempate ni la decisión sobre lo declarado (eso va en `detalle`).
     *
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function publicoDeFinales(array $resultado): array
    {
        return [
            'curricular' => $resultado['curricular'],
            'entrevista' => $resultado['entrevista'],
            'total' => $resultado['total'],
            'bonificaciones' => (object) $resultado['bonificaciones'],
            'final' => $resultado['final'],
        ];
    }
}
