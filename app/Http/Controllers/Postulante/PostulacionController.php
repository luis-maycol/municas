<?php

namespace App\Http\Controllers\Postulante;

use App\Http\Controllers\Controller;
use App\Models\Postulante;
use App\Models\User;
use App\Services\PostulacionesDelPostulante;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResumenDePostulacion;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mis postulaciones» (FR-027, FR-028, R-91): las del postulante en sesión en todas las
 * municipalidades, también las suspendidas o dadas de baja. Todo sale del lector de ADR-10; la
 * ruta no recibe ningún identificador.
 */
class PostulacionController extends Controller
{
    public function index(Request $request, PostulacionesDelPostulante $postulaciones, RelojDeBaseDeDatos $reloj): Response
    {
        $usuario = $request->user();
        $postulante = $usuario instanceof User ? $usuario->postulante : null;

        abort_unless($postulante instanceof Postulante, 403);

        return Inertia::render('postulante/postulaciones/index', [
            'postulaciones' => array_map(
                fn (ResumenDePostulacion $resumen): array => $resumen->aProps(),
                $postulaciones->listar($postulante),
            ),
            'hora_servidor' => $reloj->ahora()->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ]);
    }
}
