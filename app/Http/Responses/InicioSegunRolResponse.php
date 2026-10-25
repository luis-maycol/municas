<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Destino tras iniciar sesión, registrarse o verificar el correo. El postulante va a su
 * perfil: /dashboard exige `verified` y, sin verificar, lo dejaría atrapado en /email/verify
 * (FR-012). El personal, el Súper Admin y las peticiones JSON siguen con la respuesta de Fortify.
 */
class InicioSegunRolResponse implements LoginResponse, RegisterResponse, TwoFactorLoginResponse, VerifyEmailResponse
{
    public function __construct(private Responsable $respuestaDeFortify, private ?string $aviso = null) {}

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $cuenta = $request->user();

        if ($request->wantsJson() || ! $cuenta instanceof User || ! $cuenta->esPostulante()) {
            return $this->respuestaDeFortify->toResponse($request);
        }

        if ($this->aviso !== null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $this->aviso]);
        }

        return redirect()->intended(route('postulante.perfil.show'));
    }
}
