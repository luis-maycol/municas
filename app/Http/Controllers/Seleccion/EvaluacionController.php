<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Enums\TipoBonificacion;
use App\Http\Controllers\Controller;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\User;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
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
            'etapas' => [$this->curricular($convocatoria, $resultados, $guarda, $esComite)],
            'puede_concluir' => false,
            'puede_declarar_desierta' => false,
            'hora_servidor' => $ahora->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'es_comite' => $esComite,
            'es_rrhh' => $usuario->rol === Rol::Rrhh && Gate::allows('gestionar', [Evaluacion::class, $convocatoria]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function curricular(Convocatoria $convocatoria, ResultadosDeEtapa $resultados, GuardaDeEvaluacion $guarda, bool $esComite): array
    {
        $avance = $resultados->completa($convocatoria, EtapaDeResultados::Curricular);
        $motivo = $guarda->motivoDeVentanaCerrada($convocatoria, EtapaDeResultados::Curricular);

        return [
            'etapa' => EtapaDeResultados::Curricular->value,
            'etiqueta' => EtapaDeResultados::Curricular->etiqueta(),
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
            'acta' => null,
            'publicacion_vigente' => null,
            'reclamos' => ['presentados' => 0, 'fundados_sin_publicar' => 0],
            'puede' => [
                'evaluar' => $esComite && $motivo === null,
                'generar_acta' => false,
                'subir_escaneo' => false,
                'publicar' => false,
            ],
        ];
    }
}
