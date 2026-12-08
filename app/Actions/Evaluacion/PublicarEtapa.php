<?php

namespace App\Actions\Evaluacion;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Primera publicación de una etapa (FR-024, FR-025, FR-029, R-106), por ahora la curricular.
 * Dentro del candado de `procesos_seleccion` comprueba que la etapa esté completa, que el acta
 * sea la vigente con su escaneo firmado ya verificado y que el plazo de reclamos del cronograma
 * todavía no haya empezado; inserta la publicación con la hora de la BD y una fila congelada por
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
     * @throws ValidationException con el motivo en `etapa`, `acta` o `plazo`
     */
    public function ejecutar(Convocatoria $convocatoria, EtapaDeResultados $etapa, ?Acta $acta, User $actor): Publicacion
    {
        if ($etapa !== EtapaDeResultados::Curricular) {
            throw ValidationException::withMessages(['etapa' => 'Esta etapa todavía no se puede publicar.']);
        }

        return DB::transaction(function () use ($convocatoria, $etapa, $acta, $actor): Publicacion {
            $this->guarda->bloquear($convocatoria);

            $existente = $this->publicacionExistente($convocatoria, $etapa, $acta);

            if ($existente !== null) {
                return $existente;
            }

            $avance = $this->resultados->completa($convocatoria, $etapa);

            if (! $avance->completa()) {
                throw ValidationException::withMessages(['etapa' => $avance->total === 0 ? 'No hay postulaciones enviadas que publicar.' : $avance->mensajeDeFaltantes()]);
            }

            $acta = $this->actaListaParaPublicar($convocatoria, $etapa, $acta);
            $cronograma = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();

            if ($cronograma->reclamos_inicio_en === null || $cronograma->reclamos_fin_en === null || $cronograma->reclamos_inicio_en <= $this->reloj->ahora()) {
                throw ValidationException::withMessages(['plazo' => 'Primero mueve las fechas de reclamos en el cronograma.']);
            }

            $id = Publicacion::query()->insertGetId([
                'tenant_id' => $convocatoria->tenant_id,
                'convocatoria_id' => $convocatoria->id,
                'etapa' => $etapa->value,
                'numero' => 1,
                'acta_id' => $acta->id,
                'publicada_por' => $actor->id,
                'publicada_en' => $this->reloj->expresionAhora(),
                'reclamos_inicio_en' => $cronograma->reclamos_inicio_en->format('Y-m-d H:i:s.u'),
                'reclamos_fin_en' => $cronograma->reclamos_fin_en->format('Y-m-d H:i:s.u'),
                'created_at' => $this->reloj->expresionAhora(),
            ]);

            $this->insertarResultados($convocatoria, $id, $acta);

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
    private function insertarResultados(Convocatoria $convocatoria, int $publicacionId, Acta $acta): void
    {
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
                    'orden_merito' => null,
                    'publico' => json_encode((object) [], JSON_THROW_ON_ERROR),
                    'detalle' => json_encode([
                        'requisitos' => $resultado['requisitos'],
                        'bonificaciones' => $resultado['bonificaciones'],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    'puede_reclamar' => true,
                    'created_at' => $this->reloj->expresionAhora(),
                ];
            }
        }

        foreach (array_chunk($filas, self::LOTE) as $lote) {
            ResultadoPublicado::query()->insert($lote);
        }
    }
}
