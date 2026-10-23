<?php

namespace App\Http\Controllers\Rrhh;

use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Personal de la municipalidad actual (FR-008, FR-015). El Global Scope de `User` limita
 * toda consulta (y el binding de `{usuario}`) al tenant que fijó `ResolverMunicipalidad`,
 * así que un ID de otra municipalidad responde 404.
 */
class UsuarioController extends Controller
{
    public function index(Municipalidad $municipalidad): Response
    {
        Gate::authorize('viewAny', [User::class, $municipalidad]);

        return Inertia::render('rrhh/usuarios/index', [
            'usuarios' => User::query()
                ->whereIn('rol', [Rol::Rrhh, Rol::Evaluador])
                ->orderBy('name')
                ->paginate(20)
                ->through(fn (User $usuario): array => $this->resumen($usuario)),
        ]);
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
