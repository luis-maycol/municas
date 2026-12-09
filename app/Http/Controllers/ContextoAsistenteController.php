<?php

namespace App\Http\Controllers;

use App\Services\ContextoDelAsistente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Contexto público del asistente virtual (FR-020, FR-021, R-122, contracts/asistente §1). Lo
 * lee el Worker del borde: sin sesión, sin cookies y cacheable 5 minutos. Un parámetro con otro
 * formato responde 422 en JSON (nunca la redirección de la validación web).
 */
class ContextoAsistenteController extends Controller
{
    public function __invoke(Request $request, ContextoDelAsistente $contexto): JsonResponse
    {
        $validador = Validator::make($request->query(), [
            'municipalidad' => ['nullable', 'string', 'regex:/^[a-z0-9-]{3,40}$/'],
            'convocatoria' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($validador->fails()) {
            return response()->json(['error' => 'validacion', 'campos' => $validador->errors()->keys()], 422)
                ->header('Cache-Control', 'no-store');
        }

        $municipalidad = $request->query('municipalidad');
        $convocatoria = $request->query('convocatoria');

        return response()->json(
            $contexto->armar(
                is_string($municipalidad) ? $municipalidad : null,
                is_string($convocatoria) ? (int) $convocatoria : null,
            ),
            200,
            ['Cache-Control' => 'public, max-age=300'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
