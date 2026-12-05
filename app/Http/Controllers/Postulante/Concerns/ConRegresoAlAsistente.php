<?php

namespace App\Http\Controllers\Postulante\Concerns;

use App\Http\Controllers\Postulante\PerfilController;
use App\Services\PostulacionesDelPostulante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Regreso al asistente tras agregar al perfil lo que faltaba (T450, FR-011, FR-013). El pedido
 * solo lleva el ID de la convocatoria en `?regreso=`, nunca una URL, y solo vale si el
 * postulante en sesión tiene una postulación en ella; cualquier otro valor se ignora.
 */
trait ConRegresoAlAsistente
{
    /**
     * @return array{municipalidad: string, convocatoria: int}|null
     */
    private static function regreso(Request $request): ?array
    {
        $pedido = $request->query('regreso');

        if (! is_string($pedido) || ! ctype_digit($pedido)) {
            return null;
        }

        $convocatoriaId = (int) $pedido;
        $slug = app(PostulacionesDelPostulante::class)
            ->municipalidadDe($convocatoriaId, PerfilController::postulanteDe($request));

        return $slug === null ? null : ['municipalidad' => $slug, 'convocatoria' => $convocatoriaId];
    }

    /**
     * Al paso «Expediente» del asistente del que vino; si no vino de él, al perfil.
     */
    private static function despuesDeAgregar(Request $request): RedirectResponse
    {
        $regreso = self::regreso($request);

        return $regreso === null
            ? to_route('postulante.perfil.show')
            : to_route('postulacion.show', [$regreso['municipalidad'], $regreso['convocatoria'], 'paso' => 'expediente']);
    }
}
