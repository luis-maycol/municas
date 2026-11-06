<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Página pública de la política de privacidad que se acepta al registrarse o al pedir una
 * demo; muestra la versión que se guarda con la aceptación (FR-010f, FR-017), el plazo de
 * conservación de las demos y el correo para pedir que se borren antes (FR-022b).
 */
class PoliticaPrivacidadController extends Controller
{
    public function __invoke(): Response
    {
        $correo = trim((string) config('municas.correo_contacto'));

        return Inertia::render('legal/politica-privacidad', [
            'version' => config('municas.politica_privacidad_version'),
            'conservacion_meses' => (int) config('municas.demo_conservacion_meses'),
            'correo_contacto' => $correo === '' ? null : $correo,
        ]);
    }
}
