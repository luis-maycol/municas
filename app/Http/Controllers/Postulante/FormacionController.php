<?php

namespace App\Http\Controllers\Postulante;

use App\Enums\NivelFormacion;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulante\Concerns\ConRegresoAlAsistente;
use App\Http\Requests\Postulante\GuardarFormacionRequest;
use App\Models\FormacionAcademica;
use App\Models\Postulante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formación del postulante en sesión (FR-013). `{formacion}` se busca solo entre las suyas:
 * la de otro postulante responde 404, igual que una inexistente. El tope se comprueba con la
 * fila del postulante bloqueada, para que dos altas simultáneas no lo superen.
 */
class FormacionController extends Controller
{
    use ConRegresoAlAsistente;

    public const TOPE = 20;

    public function create(Request $request): Response
    {
        $postulante = PerfilController::postulanteDe($request);

        return Inertia::render('postulante/formacion/create', [
            'niveles' => self::niveles(),
            'registradas' => $postulante->formaciones()->count(),
            'tope' => self::TOPE,
            'regreso' => self::regreso($request),
        ]);
    }

    public function store(GuardarFormacionRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $postulante = Postulante::query()->lockForUpdate()->findOrFail(PerfilController::postulanteDe($request)->id);

            if ($postulante->formaciones()->count() >= self::TOPE) {
                throw ValidationException::withMessages([
                    'formacion' => 'Puedes registrar como máximo '.self::TOPE.' formaciones. Elimina una para agregar otra.',
                ]);
            }

            $postulante->formaciones()->create($request->validated());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Agregamos la formación a tu perfil.']);

        return self::despuesDeAgregar($request);
    }

    public function edit(Request $request, string $formacion): Response
    {
        $registro = self::propia($request, $formacion);

        return Inertia::render('postulante/formacion/edit', [
            'formacion' => [
                'id' => $registro->id,
                'nivel' => $registro->nivel->value,
                'institucion' => $registro->institucion,
                'carrera' => $registro->carrera,
                'fecha_obtencion' => $registro->fecha_obtencion->toDateString(),
            ],
            'niveles' => self::niveles(),
        ]);
    }

    public function update(GuardarFormacionRequest $request, string $formacion): RedirectResponse
    {
        self::propia($request, $formacion)->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos los cambios de la formación.']);

        return to_route('postulante.perfil.show');
    }

    public function destroy(Request $request, string $formacion): RedirectResponse
    {
        self::propia($request, $formacion)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Eliminamos la formación de tu perfil.']);

        return to_route('postulante.perfil.show');
    }

    private static function propia(Request $request, string $id): FormacionAcademica
    {
        return PerfilController::postulanteDe($request)->formaciones()->findOrFail($id);
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    private static function niveles(): array
    {
        return array_map(
            fn (NivelFormacion $nivel): array => ['valor' => $nivel->value, 'etiqueta' => $nivel->etiqueta()],
            NivelFormacion::cases(),
        );
    }
}
