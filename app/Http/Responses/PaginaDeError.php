<?php

namespace App\Http\Responses;

use App\Exceptions\ConstanciaNoEncontradaException;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Páginas de error con el diseño de MuniCAS (403, 404, 419, 429, 500 y 503): logo, título,
 * explicación en trato neutro y «Volver al inicio» según la sesión. Nunca muestran el mensaje
 * técnico ni la traza; las respuestas JSON y las respuestas ya armadas
 * (`HttpResponseException`, como el 429 de la demo) no cambian.
 *
 * El 404 de un recurso inexistente y el de uno ajeno usan la misma página y los mismos props
 * (FR-015, SC-002).
 */
class PaginaDeError
{
    /**
     * Título (el del `<title>` del servidor y del `h1`) y explicación de cada código.
     *
     * @var array<int, array{titulo: string, explicacion: string}>
     */
    private const TEXTOS = [
        403 => [
            'titulo' => 'Acceso denegado',
            'explicacion' => 'Esta sección no está disponible para la cuenta actual.',
        ],
        404 => [
            'titulo' => 'Página no encontrada',
            'explicacion' => 'La página no existe o no está disponible para esta cuenta. Conviene revisar la dirección o volver al inicio.',
        ],
        419 => [
            'titulo' => 'La página expiró',
            'explicacion' => 'La página estuvo abierta demasiado tiempo y, por seguridad, ya no puede enviar datos. Al volver a cargarla se puede continuar.',
        ],
        429 => [
            'titulo' => 'Demasiadas solicitudes',
            'explicacion' => 'Se hicieron demasiadas solicitudes en poco tiempo. Conviene esperar unos minutos antes de intentarlo de nuevo.',
        ],
        500 => [
            'titulo' => 'Error del servidor',
            'explicacion' => 'Ocurrió un problema inesperado y no se pudo completar la operación. Conviene intentarlo de nuevo en unos minutos.',
        ],
        503 => [
            'titulo' => 'Servicio no disponible',
            'explicacion' => 'MuniCAS está en mantenimiento o no puede atender en este momento. Conviene intentarlo de nuevo en unos minutos.',
        ],
    ];

    /**
     * Mensaje por defecto de AuthorizationException, en inglés y sin traducción.
     */
    private const MENSAJE_GENERICO_DE_AUTORIZACION = 'This action is unauthorized.';

    public static function renderizar(Response $respuesta, Throwable $excepcion, Request $peticion): Response
    {
        $codigo = $respuesta->getStatusCode();

        if (! array_key_exists($codigo, self::TEXTOS)
            || $peticion->expectsJson()
            || $peticion->is('api/*')
            || $respuesta instanceof JsonResponse
            || $excepcion instanceof HttpResponseException
            // En desarrollo, el 500 conserva la página de diagnóstico de Laravel.
            || ($codigo === 500 && config('app.debug'))) {
            return $respuesta;
        }

        try {
            $pagina = Inertia::render($codigo === 404 ? 'errors/no-encontrado' : 'errors/error', [
                'paginaDeError' => [
                    'codigo' => $codigo,
                    'titulo' => self::TEXTOS[$codigo]['titulo'],
                    'explicacion' => self::explicacion($codigo, $excepcion),
                    'inicio' => self::inicio($peticion),
                ],
            ])->toResponse($peticion)->setStatusCode($codigo);
        } catch (Throwable) {
            // Si la página no se puede armar (p. ej., la BD no responde), queda la de Laravel.
            return $respuesta;
        }

        if ($respuesta->headers->has('Retry-After')) {
            $pagina->headers->set('Retry-After', $respuesta->headers->get('Retry-After'));
        }

        return $pagina;
    }

    /**
     * El 403 muestra el motivo escrito por MuniCAS (`abort(403, '…')` o `Response::deny('…')`);
     * los demás códigos, solo el texto fijo: el mensaje de la excepción puede ser técnico.
     */
    private static function explicacion(int $codigo, Throwable $excepcion): string
    {
        if ($excepcion instanceof ConstanciaNoEncontradaException) {
            return $excepcion->getMessage();
        }

        $mensaje = trim($excepcion->getMessage());

        if ($codigo === 403
            && $excepcion instanceof HttpExceptionInterface
            && $mensaje !== ''
            && $mensaje !== self::MENSAJE_GENERICO_DE_AUTORIZACION) {
            return $mensaje;
        }

        return self::TEXTOS[$codigo]['explicacion'];
    }

    /**
     * Destino de «Volver al inicio», como «Ir a mi panel» de la landing (FR-014): React elige
     * la ruta de Wayfinder; sin sesión, la portada.
     */
    private static function inicio(Request $peticion): ?string
    {
        try {
            $usuario = $peticion->user();
        } catch (Throwable) {
            return null;
        }

        if (! $usuario instanceof User) {
            return null;
        }

        return $usuario->esPostulante() ? 'postulante' : 'panel';
    }
}
