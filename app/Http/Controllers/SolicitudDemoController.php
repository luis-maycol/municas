<?php

namespace App\Http\Controllers;

use App\Actions\Demos\RegistrarSolicitudDemo;
use App\Http\Requests\SolicitarDemoRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Recepción de la solicitud de demo de la landing (FR-017 a FR-019, R-26). Un envío
 * automatizado recibe exactamente la misma respuesta que uno válido, sin guardarse.
 */
class SolicitudDemoController extends Controller
{
    public function store(SolicitarDemoRequest $request, RegistrarSolicitudDemo $registrar): RedirectResponse
    {
        if (! $request->esAutomatizada()) {
            $registrar->ejecutar($request->datos());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recibimos tu solicitud; te escribiremos al correo que indicaste.']);

        return to_route('home');
    }
}
