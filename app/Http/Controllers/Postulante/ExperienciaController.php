<?php

namespace App\Http\Controllers\Postulante;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulante\Concerns\ConRegresoAlAsistente;
use App\Http\Requests\Postulante\GuardarExperienciaRequest;
use App\Models\ExperienciaLaboral;
use App\Models\Postulante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Experiencia del postulante en sesión (FR-013). `{experiencia}` se busca solo entre las
 * suyas: la de otro postulante responde 404, igual que una inexistente. El tope se comprueba
 * con la fila del postulante bloqueada.
 */
class ExperienciaController extends Controller
{
    use ConRegresoAlAsistente;

    public const TOPE = 30;

    public function create(Request $request): Response
    {
        return Inertia::render('postulante/experiencia/create', [
            'registradas' => PerfilController::postulanteDe($request)->experiencias()->count(),
            'tope' => self::TOPE,
            'regreso' => self::regreso($request),
        ]);
    }

    public function store(GuardarExperienciaRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $postulante = Postulante::query()->lockForUpdate()->findOrFail(PerfilController::postulanteDe($request)->id);

            if ($postulante->experiencias()->count() >= self::TOPE) {
                throw ValidationException::withMessages([
                    'experiencia' => 'Puedes registrar como máximo '.self::TOPE.' experiencias. Elimina una para agregar otra.',
                ]);
            }

            $postulante->experiencias()->create($request->validated());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Agregamos la experiencia a tu perfil.']);

        return self::despuesDeAgregar($request);
    }

    public function edit(Request $request, string $experiencia): Response
    {
        $registro = self::propia($request, $experiencia);

        return Inertia::render('postulante/experiencia/edit', [
            'experiencia' => [
                'id' => $registro->id,
                'entidad' => $registro->entidad,
                'cargo' => $registro->cargo,
                'funciones' => $registro->funciones,
                'fecha_inicio' => $registro->fecha_inicio->toDateString(),
                'fecha_fin' => $registro->fecha_fin?->toDateString(),
                'actual' => $registro->actual,
                'es_sector_publico' => $registro->es_sector_publico,
            ],
        ]);
    }

    public function update(GuardarExperienciaRequest $request, string $experiencia): RedirectResponse
    {
        self::propia($request, $experiencia)->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos los cambios de la experiencia.']);

        return to_route('postulante.perfil.show');
    }

    public function destroy(Request $request, string $experiencia): RedirectResponse
    {
        self::propia($request, $experiencia)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Eliminamos la experiencia de tu perfil.']);

        return to_route('postulante.perfil.show');
    }

    private static function propia(Request $request, string $id): ExperienciaLaboral
    {
        return PerfilController::postulanteDe($request)->experiencias()->findOrFail($id);
    }
}
