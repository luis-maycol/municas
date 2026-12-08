<?php

namespace App\Actions\Evaluacion;

use App\Enums\CondicionFinal;
use App\Enums\EtapaDeResultados;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Publicacion;
use App\Models\ResultadoPublicado;
use App\Models\User;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Primera publicación de una etapa (FR-024, FR-025, FR-029, R-106): la curricular y los finales.
 * Dentro del candado de `procesos_seleccion` comprueba que la etapa esté completa (en los finales,
 * la entrevista de todas las aptas), que el acta sea la vigente con su escaneo firmado ya
 * verificado y el plazo de reclamos: el del cronograma, que todavía no debe haber empezado, en la
 * curricular; el que ingresa RRHH, con inicio posterior a la hora de la BD, en los finales; inserta la publicación con la hora de la BD y una fila congelada por
 * postulación, armada desde la misma instantánea del acta. Corregir una marca después no cambia
 * lo publicado. Pedirla otra vez con la misma acta devuelve la publicación existente.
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
     * @param  CarbonImmutable|null  $reclamosInicio  inicio del plazo ingresado por RRHH, en UTC (solo los finales)
     * @param  CarbonImmutable|null  $reclamosFin  fin del plazo (el minuto siguiente al último incluido), en UTC
     *
     * @throws ValidationException con el motivo en `etapa`, `acta`, `plazo`, `reclamos_inicio` o `reclamos_fin`
     */
    public function ejecutar(Convocatoria $convocatoria, EtapaDeResultados $etapa, ?Acta $acta, User $actor, ?CarbonImmutable $reclamosInicio = null, ?CarbonImmutable $reclamosFin = null): Publicacion
    {
        if ($etapa === EtapaDeResultados::Entrevista) {
            throw ValidationException::withMessages(['etapa' => 'Esta etapa todavía no se puede publicar.']);
        }

        return DB::transaction(function () use ($convocatoria, $etapa, $acta, $actor, $reclamosInicio, $reclamosFin): Publicacion {
            $this->guarda->bloquear($convocatoria);

            $existente = $this->publicacionExistente($convocatoria, $etapa, $acta);

            if ($existente !== null) {
                return $existente;
            }

            $avance = $this->resultados->completa($convocatoria, $etapa);

            if (! $avance->completa()) {
                throw ValidationException::withMessages(['etapa' => $avance->total === 0
                    ? ($etapa === EtapaDeResultados::Finales ? GenerarActa::SIN_APTAS : 'No hay postulaciones enviadas que publicar.')
                    : $avance->mensajeDeFaltantes()]);
            }

            $acta = $this->actaListaParaPublicar($convocatoria, $etapa, $acta);
            [$inicio, $fin] = $this->plazoDeReclamos($convocatoria, $etapa, $reclamosInicio, $reclamosFin);

            $id = Publicacion::query()->insertGetId([
                'tenant_id' => $convocatoria->tenant_id,
                'convocatoria_id' => $convocatoria->id,
                'etapa' => $etapa->value,
                'numero' => 1,
                'acta_id' => $acta->id,
                'publicada_por' => $actor->id,
                'publicada_en' => $this->reloj->expresionAhora(),
                'reclamos_inicio_en' => $inicio->format('Y-m-d H:i:s.u'),
                'reclamos_fin_en' => $fin->format('Y-m-d H:i:s.u'),
                'created_at' => $this->reloj->expresionAhora(),
            ]);

            $this->insertarResultados($convocatoria, $id, $acta, $etapa);

            $publicacion = Publicacion::query()->useWritePdo()->findOrFail($id);

            $this->auditor->registrar('etapa.publicada', $publicacion, [
                'etapa' => $etapa->value,
                'numero' => $publicacion->numero,
                'acta_id' => $acta->id,
                'reclamos_inicio_en' => $publicacion->reclamos_inicio_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'reclamos_fin_en' => $publicacion->reclamos_fin_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            ]);

            $this->catalogo->invalidarConvocatoria($convocatoria);

            return $publicacion;
        });
    }

    /**
     * El plazo de reclamos en UTC: el del cronograma en la curricular y el ingresado por RRHH en
     * los finales, que debe empezar después de este momento (hora de la BD) y terminar después de
     * empezar.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     *
     * @throws ValidationException
     */
    private function plazoDeReclamos(Convocatoria $convocatoria, EtapaDeResultados $etapa, ?CarbonImmutable $inicio, ?CarbonImmutable $fin): array
    {
        $ahora = $this->reloj->ahora();

        if ($etapa === EtapaDeResultados::Curricular) {
            $cronograma = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();

            if ($cronograma->reclamos_inicio_en === null || $cronograma->reclamos_fin_en === null || $cronograma->reclamos_inicio_en <= $ahora) {
                throw ValidationException::withMessages(['plazo' => 'Primero mueve las fechas de reclamos en el cronograma.']);
            }

            return [$cronograma->reclamos_inicio_en, $cronograma->reclamos_fin_en];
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
     * La publicación de esa misma acta (reintento) o error si la etapa ya se publicó con otra: las
     * nuevas publicaciones llegan con los reclamos.
     */
    private function publicacionExistente(Convocatoria $convocatoria, EtapaDeResultados $etapa, ?Acta $acta): ?Publicacion
    {
        $publicadas = Publicacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('etapa', $etapa)
            ->useWritePdo()
            ->get();

        if ($publicadas->isEmpty()) {
            return null;
        }

        $deEstaActa = $acta === null ? null : $publicadas->firstWhere('acta_id', $acta->id);

        return $deEstaActa ?? throw ValidationException::withMessages(['etapa' => 'Esta etapa ya se publicó.']);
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
            throw ValidationException::withMessages(['acta' => 'Falta el acta firmada: sube el escaneo y espera a que se verifique.']);
        }

        return $acta;
    }

    /**
     * Una fila por postulación desde la instantánea congelada del acta: lo público en columnas y
     * `publico`; lo privado (observaciones, decisión de bonificaciones) en `detalle`. En la
     * primera publicación todos pueden reclamar.
     */
    private function insertarResultados(Convocatoria $convocatoria, int $publicacionId, Acta $acta, EtapaDeResultados $etapa): void
    {
        $finales = $etapa === EtapaDeResultados::Finales;
        $filas = [];

        foreach ((array) $acta->resultados['puestos'] as $puesto) {
            foreach (array_values((array) $puesto['resultados']) as $indice => $resultado) {
                $filas[] = [
                    'tenant_id' => $convocatoria->tenant_id,
                    'publicacion_id' => $publicacionId,
                    'postulacion_id' => $resultado['postulacion_id'],
                    'puesto_id' => $puesto['id'],
                    'posicion' => $indice + 1,
                    'codigo' => $resultado['codigo'],
                    'nombres' => $resultado['nombres'],
                    'dni_parcial' => $resultado['dni_parcial'],
                    'resultado' => $resultado['resultado'],
                    'orden_merito' => $finales ? $resultado['orden_merito'] : null,
                    'publico' => json_encode($finales ? $this->publicoDeFinales($resultado) : (object) [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'detalle' => json_encode($finales
                        ? ['justificacion_desempate' => $resultado['justificacion_desempate']]
                        : ['requisitos' => $resultado['requisitos'], 'bonificaciones' => $resultado['bonificaciones']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    'puede_reclamar' => ! $finales || $resultado['resultado'] !== CondicionFinal::NoApto->value,
                    'created_at' => $this->reloj->expresionAhora(),
                ];
            }
        }

        foreach (array_chunk($filas, self::LOTE) as $lote) {
            ResultadoPublicado::query()->insert($lote);
        }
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
