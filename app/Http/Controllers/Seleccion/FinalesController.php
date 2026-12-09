<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\ConcluirConvocatoria;
use App\Actions\Evaluacion\GenerarActa;
use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Enums\CondicionFinal;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\ArmadoDeCalculo;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resultados finales de la convocatoria (FR-014 a FR-019): por puesto, lo que calcula
 * `CalculadoraDeResultados` (total, bonificaciones, final, orden y condición), los empates sin
 * resolver y si algún puesto queda desierto. Con una entrevista sin registrar no calcula y trae
 * el `bloqueo` con cuántas faltan. Los puntajes viajan en centésimas enteras. Ver es de RRHH y del
 * comité tras el cierre; desempatar, solo del comité; concluir, solo de RRHH.
 */
class FinalesController extends Controller
{
    public function index(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ResultadosDeEtapa $resultados, ArmadoDeCalculo $armado, GuardaDeEvaluacion $guarda, ConcluirConvocatoria $concluir, RelojDeBaseDeDatos $reloj): Response
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $avance = $resultados->completa($convocatoria, EtapaDeResultados::Finales);
        $bloqueo = match (true) {
            $avance->total === 0 => GenerarActa::SIN_APTAS,
            ! $avance->completa() => $avance->mensajeDeFaltantes(),
            default => null,
        };
        $publicada = Publicacion::query()->where('convocatoria_id', $convocatoria->id)->where('etapa', EtapaDeResultados::Finales)->useWritePdo()->exists();
        $esRrhh = $usuario->rol === Rol::Rrhh && Gate::allows('gestionar', [Evaluacion::class, $convocatoria]);
        $motivoDeConclusion = $esRrhh ? $concluir->motivoDeBloqueo($convocatoria) : 'Solo RRHH concluye la convocatoria.';
        $puestos = $convocatoria->puestos()->orderBy('orden')->orderBy('id')->get();
        $configuracion = $armado->configuracion($convocatoria);

        $conCalculo = $bloqueo === null;
        $reclamos = $guarda->reclamosPendientesDeCorregir($convocatoria, EtapaDeResultados::Finales);
        // «Corregido por el reclamo»: la auditoría liga cada cambio hecho con un reclamo (FR-031).
        $corregidos = $reclamos === [] ? [] : Auditoria::query()
            ->where('accion', 'like', 'evaluacion.%')
            ->whereIn('detalle->reclamo_id', array_map(fn (Reclamo $reclamo): int => $reclamo->id, array_values($reclamos)))
            ->get()
            ->map(fn (Auditoria $auditoria): int => (int) data_get($auditoria->detalle, 'reclamo_id'))
            ->unique()
            ->all();
        $corregido = fn (Reclamo $reclamo): bool => in_array($reclamo->id, $corregidos, true);
        $instantanea = $conCalculo ? $resultados->instantanea($convocatoria, EtapaDeResultados::Finales) : null;
        $porPuesto = collect((array) ($instantanea['puestos'] ?? []))->keyBy('id');

        return Inertia::render('seleccion/evaluacion/finales', [
            'convocatoria' => [
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'version' => Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->value('version'),
                'estado_efectivo' => EstadoEfectivo::de($convocatoria, $reloj->ahora())->value,
            ],
            'avance' => ['registradas' => $avance->evaluadas, 'total' => $avance->total],
            'pesos' => ['curricular' => $configuracion->pesoCurricular, 'entrevista' => $configuracion->pesoEntrevista],
            'puestos' => $puestos->map(fn ($puesto): array => [
                'id' => $puesto->id,
                'cargo' => $puesto->cargo,
                'plazas' => $puesto->plazas,
                'desierto' => $conCalculo && (bool) data_get($porPuesto->get($puesto->id), 'desierto', false),
                'resultados' => array_map(fn (array $fila): array => [
                    'postulacion_id' => $fila['postulacion_id'],
                    'codigo' => $this->codigoVisible($fila['codigo']),
                    'nombres' => $fila['nombres'],
                    'condicion' => $fila['resultado'],
                    'condicion_etiqueta' => CondicionFinal::from($fila['resultado'])->etiqueta(),
                    'orden_merito' => $fila['orden_merito'],
                    'curricular' => $fila['curricular'],
                    'entrevista' => $fila['entrevista'],
                    'total' => $fila['total'],
                    'bonificaciones' => (object) $fila['bonificaciones'],
                    'final' => $fila['final'],
                    'empatado' => $fila['empatado'],
                    'justificacion_desempate' => $fila['justificacion_desempate'],
                    'reclamo_fundado' => isset($reclamos[$fila['postulacion_id']]) ? ['id' => $reclamos[$fila['postulacion_id']]->id, 'numero' => $reclamos[$fila['postulacion_id']]->numeroVisible(), 'corregido' => $corregido($reclamos[$fila['postulacion_id']])] : null,
                ], array_values((array) data_get($porPuesto->get($puesto->id), 'resultados', []))),
            ])->all(),
            'empates' => $conCalculo ? $this->empates($convocatoria, $armado, $reclamos) : [],
            'desierto' => $conCalculo && $puestos->isNotEmpty() && $puestos->every(fn ($puesto): bool => (bool) data_get($porPuesto->get($puesto->id), 'desierto', false)),
            'bloqueo' => $bloqueo,
            'puede_desempatar' => $conCalculo && Gate::allows('evaluar', [Evaluacion::class, $convocatoria])
                && ((! $publicada && $guarda->motivoDeVentanaCerrada($convocatoria, EtapaDeResultados::Finales) === null) || $reclamos !== []),
            'conclusion' => ['puede' => $esRrhh && $motivoDeConclusion === null, 'motivo' => $motivoDeConclusion],
            'es_rrhh' => $esRrhh,
        ]);
    }

    /**
     * Los grupos que siguen empatados sin una prioridad del comité, con los códigos para mostrarlos.
     *
     * @param  array<int, Reclamo>  $reclamos  reclamos fundados que habilitan corregir, por id de postulación
     * @return list<array{puesto_id: int, cruza_limite: bool, postulaciones: list<array{id: int, codigo: string}>, reclamo_fundado: array{id: int, numero: string}|null}>
     */
    private function empates(Convocatoria $convocatoria, ArmadoDeCalculo $armado, array $reclamos): array
    {
        $empates = $armado->calcular($convocatoria)->empates;
        $codigos = Postulacion::query()
            ->whereIn('id', array_merge(...array_column($empates, 'postulaciones') ?: [[]]))
            ->useWritePdo()
            ->get()
            ->mapWithKeys(fn (Postulacion $postulacion): array => [$postulacion->id => $postulacion->codigoVisible()]);

        return array_map(function (array $empate) use ($codigos, $reclamos): array {
            $reclamo = collect($empate['postulaciones'])->map(fn (int $id): ?Reclamo => $reclamos[$id] ?? null)->filter()->first();

            return [
                'puesto_id' => $empate['puesto_id'],
                'cruza_limite' => $empate['cruza_limite'],
                'postulaciones' => array_map(fn (int $id): array => ['id' => $id, 'codigo' => (string) $codigos->get($id, '')], $empate['postulaciones']),
                'reclamo_fundado' => $reclamo === null ? null : ['id' => $reclamo->id, 'numero' => $reclamo->numeroVisible()],
            ];
        }, $empates);
    }

    /**
     * El código como se muestra: `XXXXX-XXXXX`, igual que `Postulacion::codigoVisible()`.
     */
    private function codigoVisible(string $codigo): string
    {
        return substr($codigo, 0, 5).'-'.substr($codigo, 5);
    }
}
