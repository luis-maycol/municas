<?php

namespace App\Http\Controllers;

use App\Actions\Invitaciones\AceptarInvitacion;
use App\Enums\EstadoInvitacion;
use App\Exceptions\InvitacionRechazadaException;
use App\Http\Requests\AceptarInvitacionRequest;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Activación de una invitación por enlace (FR-007, R-04). Es pública: la invitación se busca
 * por el SHA-256 del token fuera del aislamiento por tenant. Cualquier causa de rechazo
 * muestra el mismo mensaje neutro.
 */
class InvitacionAceptacionController extends Controller
{
    public function show(string $token, MunicipalidadActual $municipalidadActual, RelojDeBaseDeDatos $reloj): Response
    {
        $invitacion = $municipalidadActual->sinAislamiento(
            fn (): ?Invitacion => Invitacion::query()->where('token_hash', hash('sha256', $token))->first(),
        );

        $vigente = $invitacion !== null
            && $invitacion->estado === EstadoInvitacion::Pendiente
            && $invitacion->vence_en->greaterThan($reloj->ahora());

        $municipalidad = $vigente ? Municipalidad::query()->find($invitacion->tenant_id) : null;

        return Inertia::render('invitaciones/aceptar', [
            'token' => $token,
            'invitacion' => $vigente ? [
                'nombre' => $invitacion->nombre,
                'email' => $invitacion->email,
                'rol' => $invitacion->rol->etiqueta(),
                'razon_social' => $municipalidad?->razon_social,
            ] : null,
            'error' => $vigente ? null : InvitacionRechazadaException::invalida()->getMessage(),
        ]);
    }

    public function store(string $token, AceptarInvitacionRequest $request, AceptarInvitacion $aceptar): RedirectResponse
    {
        try {
            $usuario = $aceptar->ejecutar($token, $request->string('password')->toString());
        } catch (InvitacionRechazadaException $excepcion) {
            return back()->withErrors(['invitacion' => $excepcion->getMessage()]);
        }

        Auth::login($usuario);
        $request->session()->regenerate();

        return to_route('security.edit');
    }
}
