<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CatalogoDePlanes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Landing comercial pública (`/`) para municipalidades (FR-011 a FR-016, R-28). Los planes
 * se leen en cada petición, sin caché, para que un precio cambiado se vea en la siguiente
 * carga (SC-004).
 */
class LandingController extends Controller
{
    public function __invoke(Request $request, CatalogoDePlanes $catalogo): Response
    {
        return Inertia::render('landing', [
            'planes' => $catalogo->visibles(),
            'precios_referenciales' => (bool) config('municas.precios_referenciales'),
            'correo_contacto' => $this->correoDeContacto(),
            'conservacion_meses' => (int) config('municas.demo_conservacion_meses'),
            'inicio' => $this->inicio($request->user()),
        ]);
    }

    /**
     * Correo de contacto (`MUNICAS_CORREO_CONTACTO`) sin espacios; vacío ⇒ nulo, y la landing
     * no ofrece la demo hasta que exista el formulario (T186).
     */
    private function correoDeContacto(): ?string
    {
        $correo = trim((string) config('municas.correo_contacto'));

        return $correo === '' ? null : $correo;
    }

    /**
     * Destino de «Ir a mi panel» según el tipo de cuenta (FR-014, contracts/rutas-http.md):
     * React elige la ruta de Wayfinder; aquí solo se decide el tipo.
     */
    private function inicio(?User $usuario): ?string
    {
        if ($usuario === null) {
            return null;
        }

        return $usuario->esPostulante() ? 'postulante' : 'panel';
    }
}
