<?php

namespace App\Http\Controllers\Postulacion;

use App\Actions\Postulaciones\ConfirmarSubidaDeSustento;
use App\Actions\Postulaciones\IniciarSubidaDeSustento;
use App\Actions\Postulaciones\QuitarSustento;
use App\Enums\TipoBonificacion;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Http\Requests\Postulacion\IniciarSubidaDeSustentoRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Sustento;
use App\Services\AlmacenDeDocumentos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Sustentos del expediente (FR-012, FR-014 a FR-016, FR-028, R-87, Regla 4). Los PDF nunca pasan
 * por PHP: `store` responde en JSON con la URL prefirmada para el `PUT` directo y `show` redirige
 * a una URL temporal `inline`. `{sustento}` llega como texto y se busca entre los sustentos de la
 * postulación del postulante en sesión (R-82): el de otro postulante responde 404.
 */
class SustentoController extends Controller
{
    use ConPostulacionDelPostulante;

    public function store(IniciarSubidaDeSustentoRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, IniciarSubidaDeSustento $iniciar): JsonResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);
        $destino = $request->enum('bonificacion', TipoBonificacion::class)
            ?? $postulacion->puesto->requisitos()->whereKey($request->integer('requisito_id'))->first();

        if ($destino === null) {
            throw ValidationException::withMessages(['requisito_id' => 'Elige un requisito del puesto al que postulas.']);
        }

        $subida = $iniciar->ejecutar(
            $postulacion,
            $destino,
            $request->string('nombre')->toString(),
            $request->integer('tamano_bytes'),
            $request->string('sha256')->toString(),
        );

        return response()->json([
            'sustento' => ['id' => $subida['sustento']->id, 'estado' => $subida['sustento']->estado->value],
            'revision' => $subida['revision'],
            'url' => $subida['url'],
            'headers' => $subida['headers'],
            'vence_en' => $subida['vence_en']->toIso8601String(),
        ]);
    }

    public function confirmar(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, string $sustento, ConfirmarSubidaDeSustento $confirmar): JsonResponse
    {
        $confirmado = $confirmar->ejecutar($this->sustentoDe($this->postulacionDe($request, $convocatoria), $sustento));

        return response()->json(['estado' => $confirmado->estado->value]);
    }

    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, string $sustento, AlmacenDeDocumentos $almacen): RedirectResponse
    {
        $propio = $this->sustentoDe($this->postulacionDe($request, $convocatoria), $sustento);

        return redirect()->away($almacen->urlDeDescarga($propio->clave, (string) preg_replace('/\.pdf$/i', '', $propio->nombre)));
    }

    public function destroy(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, string $sustento, QuitarSustento $quitar): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);
        $propio = $this->sustentoDe($postulacion, $sustento);

        $quitar->ejecutar($postulacion, $propio);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Quitamos «{$propio->nombre}» de tu expediente."]);

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'expediente']);
    }

    /**
     * Un sustento no borrado de la postulación, o 404.
     */
    private function sustentoDe(Postulacion $postulacion, string $id): Sustento
    {
        return $postulacion->sustentos()->whereKey((int) $id)->whereNull('borrado_en')->first() ?? abort(404);
    }
}
