<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Convocatorias\IniciarSubidaDeDocumento;
use App\Actions\Evaluacion\ConfirmarEscaneoDeActa;
use App\Enums\TipoDocumento;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\IniciarEscaneoDeActaRequest;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\AlmacenDeDocumentos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Escaneo firmado del acta (FR-021, FR-023, R-105). El PDF nunca pasa por PHP: `store` responde
 * en JSON con la URL prefirmada para el `PUT` directo, `confirmar` liga el documento al acta y
 * despacha la verificación, y `show` redirige a una URL temporal. Nunca es público: solo lo ven
 * RRHH y el comité. `{documento}` no es hijo del acta en el esquema, así que su pertenencia a la
 * convocatoria se comprueba aquí (otra convocatoria u otra municipalidad responde 404).
 */
class EscaneoController extends Controller
{
    public function store(IniciarEscaneoDeActaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Acta $acta, ConfirmarEscaneoDeActa $escaneo, IniciarSubidaDeDocumento $iniciar): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $escaneo->comprobarVigente($convocatoria, $acta);

        $subida = $iniciar->ejecutar(
            $convocatoria,
            TipoDocumento::ActaFirmada,
            $request->string('nombre')->toString(),
            $request->integer('tamano_bytes'),
            $actor,
        );

        return response()->json([
            'documento' => ['id' => $subida['documento']->id, 'estado' => $subida['documento']->estado->value],
            'url' => $subida['url'],
            'headers' => $subida['headers'],
            'vence_en' => $subida['vence_en']->toIso8601String(),
        ]);
    }

    public function confirmar(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Acta $acta, DocumentoConvocatoria $documento, ConfirmarEscaneoDeActa $escaneo): JsonResponse
    {
        Gate::authorize('gestionar', [Evaluacion::class, $convocatoria]);
        abort_unless($acta->convocatoria_id === $convocatoria->id && $documento->convocatoria_id === $convocatoria->id, 404);

        $escaneo->ejecutar($convocatoria, $acta, $documento);

        return response()->json(['estado' => $documento->refresh()->estado->value]);
    }

    public function show(Municipalidad $municipalidad, Convocatoria $convocatoria, Acta $acta, AlmacenDeDocumentos $almacen): RedirectResponse
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $escaneo = $acta->escaneo_documento_id === null ? null : DocumentoConvocatoria::query()->useWritePdo()->find($acta->escaneo_documento_id);
        abort_unless($escaneo?->estaVigente() === true, 404);

        return redirect()->away($almacen->urlDeDescarga($escaneo->clave, "acta-firmada-{$convocatoria->codigo}-n{$acta->numero}"));
    }
}
