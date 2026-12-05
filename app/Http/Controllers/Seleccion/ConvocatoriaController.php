<?php

namespace App\Http\Controllers\Seleccion;

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoPostulacion;
use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inicio de selección (FR-029, FR-030, R-90): RRHH ve las convocatorias de su municipalidad y el
 * evaluador, las de los comités donde es miembro vigente. El conteo de enviadas solo viaja si
 * `PostulacionPolicy::verConteo` lo permite: el evaluador no ve nada antes del cierre.
 */
class ConvocatoriaController extends Controller
{
    public function index(Request $request, Municipalidad $municipalidad, RelojDeBaseDeDatos $reloj): Response
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $ahora = $reloj->ahora();

        return Inertia::render('seleccion/index', [
            'convocatorias' => Convocatoria::query()
                ->where('estado', '<>', EstadoConvocatoria::Borrador)
                ->when($usuario->rol === Rol::Evaluador, fn (Builder $consulta) => $consulta->whereHas(
                    'miembrosComite',
                    fn (Builder $miembros) => $miembros->where('user_id', $usuario->id)->whereNull('reemplazado_en'),
                ))
                ->withCount(['postulaciones as enviadas_count' => fn (Builder $postulaciones) => $postulaciones->where('estado', EstadoPostulacion::Enviada)])
                ->orderByDesc('id')
                ->get()
                ->map(function (Convocatoria $convocatoria) use ($usuario, $ahora): array {
                    $efectivo = EstadoEfectivo::de($convocatoria, $ahora);

                    return [
                        'id' => $convocatoria->id,
                        'codigo' => $convocatoria->codigo,
                        'estado_efectivo' => $efectivo->value,
                        'estado_etiqueta' => $efectivo->etiqueta(),
                        'postulacion_cierre_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
                        'postulaciones_enviadas' => $usuario->can('verConteo', [Postulacion::class, $convocatoria])
                            ? (int) $convocatoria->getAttribute('enviadas_count')
                            : null,
                    ];
                })->values()->all(),
        ]);
    }
}
