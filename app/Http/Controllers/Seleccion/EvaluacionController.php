<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\ConfirmarEscaneoDeActa;
use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Enums\TipoBonificacion;
use App\Http\Controllers\Controller;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Puesto;
use App\Models\User;
use App\Services\AvanceDeEtapa;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de evaluación de una convocatoria (FR-001, FR-002, R-112): el avance de cada etapa y su
 * ventana, visibles para RRHH y el comité una vez cerrada la postulación. Por ahora solo la etapa
 * curricular; las actas, la publicación y las demás etapas llegan con sus historias.
 */
class EvaluacionController extends Controller
{
    public function index(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ResultadosDeEtapa $resultados, GuardaDeEvaluacion $guarda, RelojDeBaseDeDatos $reloj): Response
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $ahora = $reloj->ahora();
        $efectivo = EstadoEfectivo::de($convocatoria, $ahora);
        $esComite = Gate::allows('evaluar', [Evaluacion::class, $convocatoria]);
        $esRrhh = $usuario->rol === Rol::Rrhh && Gate::allows('gestionar', [Evaluacion::class, $convocatoria]);

        return Inertia::render('seleccion/evaluacion/index', [
            'convocatoria' => [
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'estado_efectivo' => $efectivo->value,
                'estado_etiqueta' => $efectivo->etiqueta(),
                'postulacion_cierre_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
                'bonificaciones' => array_map(fn (TipoBonificacion $tipo): string => $tipo->value, TipoBonificacion::activasEn($convocatoria)),
            ],
            'puestos' => $convocatoria->puestos()->orderBy('orden')->orderBy('id')->get()
                ->map(fn (Puesto $puesto): array => ['id' => $puesto->id, 'cargo' => $puesto->cargo, 'plazas' => $puesto->plazas])->all(),
            'etapas' => [$this->curricular($convocatoria, $resultados, $guarda, $esComite, $esRrhh, $ahora)],
            'puede_concluir' => false,
            'puede_declarar_desierta' => false,
            'hora_servidor' => $ahora->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'es_comite' => $esComite,
            'es_rrhh' => $esRrhh,
            'acta_max_bytes' => (int) config('municas.acta_max_bytes'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function curricular(Convocatoria $convocatoria, ResultadosDeEtapa $resultados, GuardaDeEvaluacion $guarda, bool $esComite, bool $esRrhh, CarbonImmutable $ahora): array
    {
        $etapa = EtapaDeResultados::Curricular;
        $avance = $resultados->completa($convocatoria, $etapa);
        $motivo = $guarda->motivoDeVentanaCerrada($convocatoria, $etapa);
        $publicacion = Publicacion::query()->where('convocatoria_id', $convocatoria->id)->where('etapa', $etapa)->orderByDesc('numero')->useWritePdo()->first();
        $ultimaActa = Acta::query()->with('escaneo')->where('convocatoria_id', $convocatoria->id)->where('etapa', $etapa)->orderByDesc('numero')->useWritePdo()->first();
        $vigente = $ultimaActa !== null && $resultados->actaVigente($convocatoria, $etapa)?->id === $ultimaActa->id;
        $escaneoListo = $vigente && $ultimaActa->escaneo?->estaVigente() === true;
        $motivos = [
            'generar_acta' => $this->motivoDeActa($esRrhh, $avance, $publicacion),
            'subir_escaneo' => $this->motivoDeEscaneo($esRrhh, $ultimaActa, $vigente, $publicacion),
            'publicar' => $this->motivoDePublicacion($esRrhh, $ultimaActa, $vigente, $escaneoListo, $publicacion, $convocatoria, $ahora),
        ];

        return [
            'etapa' => $etapa->value,
            'etiqueta' => $etapa->etiqueta(),
            'avance' => [
                'total' => $avance->total,
                'evaluadas' => $avance->evaluadas,
                'por_puesto' => array_map(
                    fn (int $puestoId, array $puesto): array => ['puesto_id' => $puestoId, ...$puesto],
                    array_keys($avance->porPuesto),
                    $avance->porPuesto,
                ),
            ],
            'ventana' => [
                'inicio' => $convocatoria->curricular_inicio_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'fin' => $convocatoria->curricular_fin_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'abierta' => $motivo === null,
                'motivo' => $motivo,
            ],
            'acta' => $ultimaActa === null ? null : [
                'id' => $ultimaActa->id,
                'numero' => $ultimaActa->numero,
                'vigente' => $vigente,
                'pdf_listo' => $ultimaActa->pdf_clave !== null,
                'escaneo' => $this->escaneo($ultimaActa->escaneo),
            ],
            'publicacion_vigente' => $publicacion === null ? null : [
                'numero' => $publicacion->numero,
                'publicada_en' => $publicacion->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'reclamos_inicio_en' => $publicacion->reclamos_inicio_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'reclamos_fin_en' => $publicacion->reclamos_fin_en?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            ],
            'reclamos' => ['presentados' => 0, 'fundados_sin_publicar' => 0],
            'puede' => [
                'evaluar' => $esComite && $motivo === null,
                'generar_acta' => $motivos['generar_acta'] === null,
                'subir_escaneo' => $motivos['subir_escaneo'] === null,
                'publicar' => $motivos['publicar'] === null,
            ],
            'motivos' => $motivos,
        ];
    }

    /**
     * @return array{id: int, estado: string, sha256: string|null, motivo: string|null}|null
     */
    private function escaneo(?DocumentoConvocatoria $escaneo): ?array
    {
        return $escaneo === null ? null : [
            'id' => $escaneo->id,
            'estado' => $escaneo->estado->value,
            'sha256' => $escaneo->sha256,
            'motivo' => $escaneo->motivo_rechazo,
        ];
    }

    private function motivoDeActa(bool $esRrhh, AvanceDeEtapa $avance, ?Publicacion $publicacion): ?string
    {
        return match (true) {
            ! $esRrhh => 'Solo RRHH genera el acta.',
            $publicacion !== null => 'Esta etapa ya se publicó.',
            $avance->total === 0 => 'No hay postulaciones enviadas que evaluar.',
            ! $avance->completa() => $avance->mensajeDeFaltantes(),
            default => null,
        };
    }

    private function motivoDeEscaneo(bool $esRrhh, ?Acta $acta, bool $vigente, ?Publicacion $publicacion): ?string
    {
        return match (true) {
            ! $esRrhh => 'Solo RRHH sube el escaneo.',
            $publicacion !== null => 'Esta etapa ya se publicó.',
            $acta === null => 'Primero genera el acta.',
            ! $vigente => ConfirmarEscaneoDeActa::ACTA_NO_VIGENTE,
            default => null,
        };
    }

    private function motivoDePublicacion(bool $esRrhh, ?Acta $acta, bool $vigente, bool $escaneoListo, ?Publicacion $publicacion, Convocatoria $convocatoria, CarbonImmutable $ahora): ?string
    {
        $cronograma = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();

        return match (true) {
            ! $esRrhh => 'Solo RRHH publica los resultados.',
            $publicacion !== null => 'Esta etapa ya se publicó.',
            $acta === null => 'Primero genera el acta.',
            ! $vigente => ConfirmarEscaneoDeActa::ACTA_NO_VIGENTE,
            ! $escaneoListo => 'Falta el acta firmada: sube el escaneo y espera a que se verifique.',
            $cronograma->reclamos_inicio_en === null || $cronograma->reclamos_inicio_en <= $ahora => 'Primero mueve las fechas de reclamos en el cronograma.',
            default => null,
        };
    }
}
