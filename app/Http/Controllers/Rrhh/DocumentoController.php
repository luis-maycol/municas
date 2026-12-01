<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\ConfirmarSubidaDeDocumento;
use App\Actions\Convocatorias\IniciarSubidaDeDocumento;
use App\Actions\Convocatorias\QuitarDocumento;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\ConfirmarSubidaRequest;
use App\Http\Requests\Rrhh\IniciarSubidaRequest;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\AlmacenDeDocumentos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Documentos de una convocatoria (FR-015, R-67, Regla 4). Los PDF nunca pasan por PHP: `store`
 * responde en JSON con la URL prefirmada para el `PUT` directo y `show` redirige a una URL
 * temporal. `{documento}` se resuelve dentro de su convocatoria y con el Global Scope: uno de
 * otra convocatoria o municipalidad responde 404.
 */
class DocumentoController extends Controller
{
    public function store(IniciarSubidaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, IniciarSubidaDeDocumento $iniciar): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $subida = $iniciar->ejecutar(
            $convocatoria,
            $request->tipo(),
            $request->string('nombre')->toString(),
            $request->integer('tamano_bytes'),
            $actor,
        );

        return response()->json([
            'documento_id' => $subida['documento']->id,
            'url' => $subida['url'],
            'headers' => $subida['headers'],
            'vence_en' => $subida['vence_en']->toIso8601String(),
        ]);
    }

    public function confirmar(ConfirmarSubidaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, DocumentoConvocatoria $documento, ConfirmarSubidaDeDocumento $confirmar): RedirectResponse
    {
        $confirmar->ejecutar($convocatoria, $documento, $request->reemplazaId(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se recibió «{$documento->nombre}». Se está verificando."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function destroy(Municipalidad $municipalidad, Convocatoria $convocatoria, DocumentoConvocatoria $documento, QuitarDocumento $quitar): RedirectResponse
    {
        Gate::authorize('update', $convocatoria);

        $quitar->ejecutar($convocatoria, $documento);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se quitó «{$documento->nombre}»."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    /**
     * Vista previa del personal: redirección a la URL temporal (también de un pendiente ya
     * subido).
     */
    public function show(Municipalidad $municipalidad, Convocatoria $convocatoria, DocumentoConvocatoria $documento, AlmacenDeDocumentos $almacen): RedirectResponse
    {
        Gate::authorize('view', $convocatoria);

        return redirect()->away($almacen->urlDeDescarga($documento->clave, $documento->nombre))->header('Cache-Control', 'no-store');
    }
}
