<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CatalogoDePlanes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Landing comercial pública (`/`) para municipalidades (FR-011 a FR-016, R-28). Los planes
 * salen de la caché del catálogo (spec 003, FR-040, R-53), que cada cambio de plan borra después
 * del commit: un precio cambiado se ve en la siguiente carga (SC-004 de la 002).
 */
class LandingController extends Controller
{
    public function __invoke(Request $request, CatalogoDePlanes $catalogo): Response
    {
        return Inertia::render('landing', [
            'planes' => $catalogo->visiblesParaLanding(),
            'precios_referenciales' => (bool) config('municas.precios_referenciales'),
            'correo_contacto' => $this->correoDeContacto(),
            'conservacion_meses' => (int) config('municas.demo_conservacion_meses'),
            'politica_version' => config('municas.politica_privacidad_version'),
            // Anti-spam (FR-019, R-26): hora de carga de PHP cifrada y autenticada.
            'marca' => Crypt::encryptString($this->horaDeCarga($request)),
            'inicio' => $this->inicio($request->user()),
        ]);
    }

    /**
     * Correo de contacto (`MUNICAS_CORREO_CONTACTO`) sin espacios; vacío ⇒ nulo, y la landing
     * no ofrece la demo.
     */
    private function correoDeContacto(): ?string
    {
        $correo = trim((string) config('municas.correo_contacto'));

        return $correo === '' ? null : $correo;
    }

    /**
     * Hora de la petición según PHP (`REQUEST_TIME`): no es hora de negocio (R-26).
     */
    private function horaDeCarga(Request $request): string
    {
        $hora = $request->server('REQUEST_TIME');

        return is_numeric($hora) ? (string) (int) $hora : '';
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
