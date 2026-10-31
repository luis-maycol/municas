<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\User;
use App\Services\FormatoDeSoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Auditoría del Súper Admin, solo lectura (FR-016, FR-018, R-11, R-20): las acciones de
 * plataforma puras (`tenant_id` nulo) y las realizadas por un Súper Admin sobre cualquier
 * municipalidad, con la municipalidad afectada. Es un listado: puede leerse de la réplica
 * (Regla 6).
 *
 * `detalle` se muestra tal como está guardado: `Auditor` ya enmascaró el DNI (`****5678`). Si
 * guarda `antes` y `despues` como objetos (`plan.actualizado`), `cambios` lleva los pares
 * legibles de lo que cambió, con los precios en soles («S/ 1,680.00»), no en céntimos. Un postulante nunca aparece con su nombre, ni como quien actúa
 * ni como sujeto.
 */
class AuditoriaController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewPlataforma', Auditoria::class);

        $registros = Auditoria::query()
            ->where(fn (Builder $consulta) => $consulta
                ->whereNull('tenant_id')
                ->orWhereIn('actor_id', User::query()->select('id')->where('rol', Rol::SuperAdmin)))
            ->orderByDesc('creado_en')
            ->orderByDesc('id')
            ->paginate(25);

        $usuarios = $this->usuariosPorId($registros);
        $municipalidades = Municipalidad::query()
            ->whereIn('id', collect($registros->items())
                ->flatMap(fn (Auditoria $registro): array => [$registro->tenant_id, $this->idDelSujeto($registro, new Municipalidad)])
                ->filter()
                ->unique())
            ->pluck('razon_social', 'id');
        $planes = Plan::query()
            ->whereIn('id', collect($registros->items())->map(fn (Auditoria $registro): ?int => $this->idDelSujeto($registro, new Plan))->filter()->unique())
            ->pluck('nombre', 'id');

        return Inertia::render('admin/auditoria/index', [
            'registros' => $registros->through(fn (Auditoria $registro): array => [
                'id' => $registro->id,
                'quien' => $this->quien($registro, $usuarios),
                'accion' => Auditoria::etiquetaDeAccion($registro->accion),
                'sujeto' => $this->sujeto($registro, $usuarios, $municipalidades, $planes),
                'municipalidad' => $registro->tenant_id === null ? null : $municipalidades->get($registro->tenant_id),
                'detalle' => $registro->detalle,
                'cambios' => Auditoria::cambiosLegibles($registro->detalle, $this->formatearValor(...)),
                'fecha' => $registro->creado_en->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Los precios se guardan en céntimos (R-21); en la auditoría se leen en soles.
     */
    private function formatearValor(string $campo, mixed $valor): mixed
    {
        return str_ends_with($campo, '_centimos') && is_int($valor) ? FormatoDeSoles::formatear($valor) : $valor;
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

        return User::query()->whereIn('id', $ids)->get(['id', 'name', 'rol'])->keyBy('id');
    }

    /**
     * @param  Collection<int, User>  $usuarios
     */
    private function quien(Auditoria $registro, Collection $usuarios): string
    {
        $actor = $registro->actor_id === null ? null : $usuarios->get($registro->actor_id);

        return match (true) {
            $registro->actor_id === null => 'Sistema',
            $actor === null => 'Cuenta eliminada',
            $actor->esPostulante() => 'Postulante',
            default => $actor->name,
        };
    }

    private function idDelSujeto(Auditoria $registro, Model $tipo): ?int
    {
        return $registro->sujeto_tipo === $tipo->getMorphClass() ? $registro->sujeto_id : null;
    }

    /**
     * @param  Collection<int, User>  $usuarios
     * @param  Collection<int, string>  $municipalidades
     * @param  Collection<int, string>  $planes
     */
    private function sujeto(Auditoria $registro, Collection $usuarios, Collection $municipalidades, Collection $planes): ?string
    {
        $id = $registro->sujeto_id;

        return match ($registro->sujeto_tipo) {
            (new User)->getMorphClass() => $this->sujetoUsuario($id === null ? null : $usuarios->get($id)),
            (new Municipalidad)->getMorphClass() => $id === null ? 'Municipalidad' : $municipalidades->get($id, 'Municipalidad'),
            (new Plan)->getMorphClass() => $id === null ? 'Plan' : 'Plan: '.$planes->get($id, '—'),
            (new Invitacion)->getMorphClass() => 'Invitación',
            (new Postulante)->getMorphClass() => 'Postulante',
            (new SolicitudCorreccionIdentidad)->getMorphClass() => 'Solicitud de corrección de identidad',
            (new SolicitudEliminacionCuenta)->getMorphClass() => 'Solicitud de eliminación de cuenta',
            default => null,
        };
    }

    private function sujetoUsuario(?User $usuario): string
    {
        if ($usuario === null || $usuario->esPostulante()) {
            return 'Usuario';
        }

        return "Usuario: {$usuario->name}";
    }
}
