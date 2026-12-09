<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\ConcluirConvocatoria;
use App\Actions\Evaluacion\ConfirmarEscaneoDeActa;
use App\Actions\Evaluacion\DeclararDesierta;
use App\Actions\Evaluacion\GenerarActa;
use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Enums\EstadoReclamo;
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
use App\Models\Reclamo;
use App\Models\User;
use App\Services\ArmadoDeCalculo;
use App\Services\AvanceDeEtapa;
use App\Services\CronogramaDeLima;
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
 * ventana, visibles para RRHH y el comité una vez cerrada la postulación: la curricular y los
 * finales, cada una con su acta, su escaneo y su publicación; más la conclusión y la declaración de
 * desierta de la convocatoria (solo RRHH).
 */
class EvaluacionController extends Controller
{
    public function index(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ResultadosDeEtapa $resultados, GuardaDeEvaluacion $guarda, RelojDeBaseDeDatos $reloj, ArmadoDeCalculo $armado, ConcluirConvocatoria $concluir, DeclararDesierta $declarar): Response
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $ahora = $reloj->ahora();
        $efectivo = EstadoEfectivo::de($convocatoria, $ahora);
        $esComite = Gate::allows('evaluar', [Evaluacion::class, $convocatoria]);
        $esRrhh = $usuario->rol === Rol::Rrhh && Gate::allows('gestionar', [Evaluacion::class, $convocatoria]);
        $motivoDeConclusion = $esRrhh ? $concluir->motivoDeBloqueo($convocatoria) : 'Solo RRHH concluye la convocatoria.';
        $motivoDeDesierta = $esRrhh ? $declarar->motivoDeBloqueo($convocatoria) : 'Solo RRHH declara desierta la convocatoria.';

        return Inertia::render('seleccion/evaluacion/index', [
            'convocatoria' => [
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'version' => Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->value('version'),
                'estado_efectivo' => $efectivo->value,
                'estado_etiqueta' => $efectivo->etiqueta(),
                'postulacion_cierre_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
                'bonificaciones' => array_map(fn (TipoBonificacion $tipo): string => $tipo->value, TipoBonificacion::activasEn($convocatoria)),
            ],
            'puestos' => $convocatoria->puestos()->orderBy('orden')->orderBy('id')->get()
                ->map(fn (Puesto $puesto): array => ['id' => $puesto->id, 'cargo' => $puesto->cargo, 'plazas' => $puesto->plazas])->all(),
            'etapas' => [
                $this->etapa(EtapaDeResultados::Curricular, $convocatoria, $resultados, $guarda, $armado, $esComite, $esRrhh, $ahora),
                $this->etapa(EtapaDeResultados::Finales, $convocatoria, $resultados, $guarda, $armado, $esComite, $esRrhh, $ahora),
            ],
            'puede_concluir' => $motivoDeConclusion === null,
            'motivo_conclusion' => $motivoDeConclusion,
            'puede_declarar_desierta' => $motivoDeDesierta === null,
            'motivo_desierta' => $motivoDeDesierta,
            'hora_servidor' => $ahora->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'es_comite' => $esComite,
            'es_rrhh' => $esRrhh,
            'acta_max_bytes' => (int) config('municas.acta_max_bytes'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function etapa(EtapaDeResultados $etapa, Convocatoria $convocatoria, ResultadosDeEtapa $resultados, GuardaDeEvaluacion $guarda, ArmadoDeCalculo $armado, bool $esComite, bool $esRrhh, CarbonImmutable $ahora): array
    {
        $finales = $etapa === EtapaDeResultados::Finales;
        $avance = $resultados->completa($convocatoria, $etapa);
        $motivo = $guarda->motivoDeVentanaCerrada($convocatoria, $etapa);
        $publicacion = Publicacion::query()->where('convocatoria_id', $convocatoria->id)->where('etapa', $etapa)->orderByDesc('numero')->useWritePdo()->first();
        $ultimaActa = Acta::query()->with('escaneo')->where('convocatoria_id', $convocatoria->id)->where('etapa', $etapa)->orderByDesc('numero')->useWritePdo()->first();
        $actaVigente = $resultados->actaVigente($convocatoria, $etapa);
        $vigente = $ultimaActa !== null && $actaVigente?->id === $ultimaActa->id;
        // FR-032: con la etapa publicada, solo se vuelve a generar, escanear y publicar si los resultados
        // cambiaron (p. ej. por un reclamo fundado): el acta de la publicación vigente ya no es la vigente.
        $sinCambiosDesdeLaPublicacion = $publicacion !== null && $actaVigente?->id === $publicacion->acta_id;
        $bloqueadaPorPublicada = $sinCambiosDesdeLaPublicacion ? $publicacion : null;
        $empate = $finales && $avance->completa() && $armado->calcular($convocatoria)->hayEmpateQueCruzaElLimite();
        $escaneoListo = $vigente && $ultimaActa->escaneo?->estaVigente() === true;
        $motivos = [
            'generar_acta' => $this->motivoDeActa($esRrhh, $avance, $bloqueadaPorPublicada, $finales, $empate),
            'subir_escaneo' => $this->motivoDeEscaneo($esRrhh, $ultimaActa, $vigente, $bloqueadaPorPublicada),
            'publicar' => $this->motivoDePublicacion($esRrhh, $ultimaActa, $vigente, $escaneoListo, $bloqueadaPorPublicada, $convocatoria, $ahora, $finales),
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
                'inicio' => ($finales ? $convocatoria->entrevista_inicio_en : $convocatoria->curricular_inicio_en)?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'fin' => ($finales ? null : $convocatoria->curricular_fin_en)?->utc()->format('Y-m-d\TH:i:s.u\Z'),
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
            'reclamos' => [
                'presentados' => Reclamo::query()
                    ->where('convocatoria_id', $convocatoria->id)
                    ->where('estado', EstadoReclamo::Presentado)
                    ->whereIn('publicacion_id', Publicacion::query()->where('convocatoria_id', $convocatoria->id)->where('etapa', $etapa)->select('id'))
                    ->useWritePdo()
                    ->count(),
                'fundados_sin_publicar' => count($guarda->reclamosPendientesDeCorregir($convocatoria, $etapa)),
            ],
            'plazo_sugerido' => $finales ? $this->plazoSugerido($ahora) : null,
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

    /**
     * Propuesta de plazo de reclamos de los finales: el día siguiente de 08:00 a 11:59, en hora de Lima.
     *
     * @return array{inicio: string, fin: string}
     */
    private function plazoSugerido(CarbonImmutable $ahora): array
    {
        $manana = $ahora->setTimezone('America/Lima')->addDay();

        return [
            'inicio' => $manana->setTime(8, 0)->format(CronogramaDeLima::FORMATO),
            'fin' => $manana->setTime(11, 59)->format(CronogramaDeLima::FORMATO),
        ];
    }

    private function motivoDeActa(bool $esRrhh, AvanceDeEtapa $avance, ?Publicacion $publicacion, bool $finales, bool $empate): ?string
    {
        return match (true) {
            ! $esRrhh => 'Solo RRHH genera el acta.',
            $publicacion !== null => 'Esta etapa ya se publicó.',
            $avance->total === 0 => $finales ? GenerarActa::SIN_APTAS : 'No hay postulaciones enviadas que evaluar.',
            ! $avance->completa() => $avance->mensajeDeFaltantes(),
            $empate => GenerarActa::EMPATE_SIN_RESOLVER,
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

    private function motivoDePublicacion(bool $esRrhh, ?Acta $acta, bool $vigente, bool $escaneoListo, ?Publicacion $publicacion, Convocatoria $convocatoria, CarbonImmutable $ahora, bool $finales): ?string
    {
        $cronograma = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();

        return match (true) {
            ! $esRrhh => 'Solo RRHH publica los resultados.',
            $publicacion !== null => 'Esta etapa ya se publicó.',
            $acta === null => 'Primero genera el acta.',
            ! $vigente => ConfirmarEscaneoDeActa::ACTA_NO_VIGENTE,
            ! $escaneoListo => 'Falta el acta firmada: falta subir el escaneo y esperar su verificación.',
            ! $finales && ($cronograma->reclamos_inicio_en === null || $cronograma->reclamos_inicio_en <= $ahora) => 'Primero mueve las fechas de reclamos en el cronograma.',
            default => null,
        };
    }
}
