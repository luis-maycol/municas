<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * Única respuesta al pedir el enlace de restablecimiento, se haya enviado o no: mismo código,
 * misma vista y mismo texto, para no revelar si el correo está registrado (FR-010e, R-17).
 */
class RestablecimientoNeutroResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public const MENSAJE = 'Si el correo está registrado, llegarán a esa dirección las instrucciones para restablecer la contraseña.';

    /**
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['message' => self::MENSAJE], 200);
        }

        return back()->with('status', self::MENSAJE);
    }
}
