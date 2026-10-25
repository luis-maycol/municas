<?php

namespace App\Http\Controllers\Rrhh;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Auditoría de la municipalidad actual, solo lectura (FR-018, R-11). El Global Scope limita
 * las filas al tenant, incluidas las acciones del Súper Admin sobre él. Es un listado: puede
 * leerse de la réplica (Regla 6).
 *
 * Quién y sujeto se resuelven también con el scope: una cuenta que no pertenece a la
 * municipalidad (el Súper Admin) se muestra como «Administración de MuniCAS», sin su nombre.
 */
class AuditoriaController extends Controller
{
    /** Etiquetas en español de las acciones de data-model.md (`auditorias.accion`). */
    private const ACCIONES = [
        'municipalidad.registrada' => 'Municipalidad registrada',
        'municipalidad.actualizada' => 'Datos de la municipalidad actualizados',
        'municipalidad.suspendida' => 'Municipalidad suspendida',
        'municipalidad.dada_de_baja' => 'Municipalidad dada de baja',
        'municipalidad.slug_corregido' => 'Identificador corto corregido',
        'invitacion.emitida' => 'Invitación emitida',
        'invitacion.usada' => 'Invitación aceptada',
        'usuario.desactivado' => 'Usuario desactivado',
        'usuario.reactivado' => 'Usuario reactivado',
        'usuario.rol_cambiado' => 'Rol cambiado',
        'doble_factor.restablecido' => 'Doble factor restablecido',
    ];

    public function index(Municipalidad $municipalidad): Response
    {
        Gate::authorize('viewAny', [Auditoria::class, $municipalidad]);

        $registros = Auditoria::query()
            ->orderByDesc('creado_en')
            ->orderByDesc('id')
            ->paginate(25);

        $usuarios = $this->usuariosPorId($registros);
        $invitaciones = $this->invitacionesPorId($registros);

        return Inertia::render('rrhh/auditoria/index', [
            'registros' => $registros->through(fn (Auditoria $registro): array => [
                'id' => $registro->id,
                'quien' => $this->quien($registro, $usuarios),
                'accion' => self::ACCIONES[$registro->accion] ?? $registro->accion,
                'sujeto' => $this->sujeto($registro, $municipalidad, $usuarios, $invitaciones),
                'fecha' => $registro->creado_en->toIso8601String(),
            ]),
        ]);
    }

    /**
     * @param  LengthAwarePaginator<int, Auditoria>  $registros
     * @return Collection<int, User>
     */
    private function usuariosPorId(LengthAwarePaginator $registros): Collection
    {
        $ids = collect($registros->items())
            ->flatMap(fn (Auditoria $registro): array => array_filter([
                $registro->actor_id,
                $registro->sujeto_tipo === (new User)->getMorphClass() ? $registro->sujeto_id : null,
            ]))
            ->unique()
            ->values();

        return User::query()->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * @param  LengthAwarePaginator<int, Auditoria>  $registros
     * @return Collection<int, Invitacion>
     */
    private function invitacionesPorId(LengthAwarePaginator $registros): Collection
    {
        $ids = collect($registros->items())
            ->filter(fn (Auditoria $registro): bool => $registro->sujeto_tipo === (new Invitacion)->getMorphClass())
            ->pluck('sujeto_id')
            ->unique()
            ->values();

        return Invitacion::query()->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * @param  Collection<int, User>  $usuarios
     */
    private function quien(Auditoria $registro, Collection $usuarios): string
    {
        if ($registro->actor_id === null) {
            return 'Sistema';
        }

        return $usuarios->get($registro->actor_id)->name ?? 'Administración de MuniCAS';
    }

    /**
     * @param  Collection<int, User>  $usuarios
     * @param  Collection<int, Invitacion>  $invitaciones
     */
    private function sujeto(Auditoria $registro, Municipalidad $municipalidad, Collection $usuarios, Collection $invitaciones): ?string
    {
        $id = $registro->sujeto_id;

        return match ($registro->sujeto_tipo) {
            (new User)->getMorphClass() => $id !== null && $usuarios->has($id) ? "Usuario: {$usuarios->get($id)?->name}" : 'Usuario',
            (new Invitacion)->getMorphClass() => $id !== null && $invitaciones->has($id) ? "Invitación: {$invitaciones->get($id)?->email}" : 'Invitación',
            (new Municipalidad)->getMorphClass() => $municipalidad->razon_social,
            default => null,
        };
    }
}
