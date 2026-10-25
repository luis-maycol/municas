<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Página pública de la política de privacidad que el ciudadano acepta al registrarse; muestra
 * la versión que se guarda con su aceptación (FR-010f).
 */
class PoliticaPrivacidadController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('legal/politica-privacidad', [
            'version' => config('municas.politica_privacidad_version'),
        ]);
    }
}
