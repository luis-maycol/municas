<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Municipalidades\CorregirIdentificadorCorto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CorregirIdentificadorRequest;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Corrección del identificador corto (FR-002c). Si hay convocatorias publicadas,
 * `CorregirIdentificadorCorto` responde 422 con el motivo.
 */
class IdentificadorController extends Controller
{
    public function update(
        CorregirIdentificadorRequest $request,
        Municipalidad $municipalidad,
        CorregirIdentificadorCorto $corregir,
    ): RedirectResponse {
        Gate::authorize('corregirIdentificador', $municipalidad);

        $corregir->ejecutar($municipalidad, $request->validated('slug'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Identificador corto corregido.']);

        return to_route('admin.municipalidades.show', $municipalidad);
    }
}
