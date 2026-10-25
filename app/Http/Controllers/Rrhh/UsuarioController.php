<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Usuarios\AsignarRol;
use App\Actions\Usuarios\CrearUsuarioDeMunicipalidad;
use App\Actions\Usuarios\DesactivarUsuario;
use App\Actions\Usuarios\ReactivarUsuario;
use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\AsignarRolRequest;
use App\Http\Requests\Rrhh\CrearUsuarioRequest;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\LimitesDelPlan;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Personal de la municipalidad actual (FR-008, FR-009, FR-015). El Global Scope de `User`
 * limita toda consulta (y el binding de `{usuario}`) al tenant que fijó
 * `ResolverMunicipalidad`, así que un ID de otra municipalidad responde 404, nunca 403. El
 * límite del plan y el último administrador los deciden las acciones con las filas bloqueadas.
 */
class UsuarioController extends Controller
{
    public function index(Request $request, Municipalidad $municipalidad, LimitesDelPlan $limites, RelojDeBaseDeDatos $reloj): Response
    {
        Gate::authorize('viewAny', [User::class, $municipalidad]);

        $ahora = $reloj->ahora();

        return Inertia::render('rrhh/usuarios/index', [
            'usuarios' => User::query()
                ->whereIn('rol', [Rol::Rrhh, Rol::Evaluador])
                ->orderBy('name')
                ->paginate(20)
                ->through(fn (User $usuario): array => $this->resumen($usuario)),
            'invitaciones' => Invitacion::query()
                ->where('estado', EstadoInvitacion::Pendiente)
                ->orderBy('vence_en')
                ->get()
                ->map(fn (Invitacion $invitacion): array => [
                    'id' => $invitacion->id,
                    'nombre' => $invitacion->nombre,
                    'email' => $invitacion->email,
                    'rol_etiqueta' => $invitacion->rol->etiqueta(),
                    'vence_en' => $invitacion->vence_en->toIso8601String(),
                    'vencida' => $invitacion->vence_en->lessThanOrEqualTo($ahora),
                ]),
            'limite' => $limites->resumenDeUsuarios($municipalidad),
            'usuarioActualId' => $request->user()?->id,
        ]);
    }

    public function create(Municipalidad $municipalidad, LimitesDelPlan $limites): Response
    {
        Gate::authorize('create', [User::class, $municipalidad]);

        return Inertia::render('rrhh/usuarios/create', [
            'limite' => $limites->resumenDeUsuarios($municipalidad),
            'roles' => array_map(
                fn (Rol $rol): array => ['valor' => $rol->value, 'etiqueta' => $rol->etiqueta()],
                [Rol::Evaluador, Rol::Rrhh],
            ),
        ]);
    }

    public function store(CrearUsuarioRequest $request, Municipalidad $municipalidad, CrearUsuarioDeMunicipalidad $crear): RedirectResponse
    {
        $crear->ejecutar(
            $municipalidad,
            $request->string('email')->toString(),
            $request->string('nombre')->toString(),
            Rol::from($request->string('rol')->toString()),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se envió la invitación al nuevo usuario.']);

        return to_route('rrhh.usuarios.index', $municipalidad);
    }

    public function update(AsignarRolRequest $request, Municipalidad $municipalidad, User $usuario, AsignarRol $asignar): RedirectResponse
    {
        $asignar->ejecutar($usuario, Rol::from($request->string('rol')->toString()));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$usuario->name} ahora tiene el rol {$usuario->rol->etiqueta()}."]);

        return to_route('rrhh.usuarios.index', $municipalidad);
    }

    public function desactivar(Request $request, Municipalidad $municipalidad, User $usuario, DesactivarUsuario $desactivar): RedirectResponse
    {
        Gate::authorize('desactivar', $usuario);

        /** @var User $actor */
        $actor = $request->user();
        $desactivar->ejecutar($usuario, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se desactivó la cuenta de {$usuario->name}."]);

        return to_route('rrhh.usuarios.index', $municipalidad);
    }

    public function reactivar(Municipalidad $municipalidad, User $usuario, ReactivarUsuario $reactivar): RedirectResponse
    {
        Gate::authorize('reactivar', $usuario);

        $reactivar->ejecutar($usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se reactivó la cuenta de {$usuario->name}."]);

        return to_route('rrhh.usuarios.index', $municipalidad);
    }

    /**
     * @return array{id: int, nombre: string, email: string|null, rol: string, rol_etiqueta: string, estado: string, estado_etiqueta: string}
     */
    private function resumen(User $usuario): array
    {
        $activo = $usuario->desactivado_en === null;

        return [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'email' => $usuario->email,
            'rol' => $usuario->rol->value,
            'rol_etiqueta' => $usuario->rol->etiqueta(),
            'estado' => $activo ? 'activo' : 'desactivado',
            'estado_etiqueta' => $activo ? 'Activo' : 'Desactivado',
        ];
    }
}
