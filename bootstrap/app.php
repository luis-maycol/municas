<?php

use App\Http\Middleware\ContextoGlobal;
use App\Http\Middleware\ContextoGlobalDeSuperAdmin;
use App\Http\Middleware\EsRol;
use App\Http\Middleware\ExigirDobleFactor;
use App\Http\Middleware\ExpirarSesionPorInactividad;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LeerDelPrimary;
use App\Http\Middleware\ModoSoloLectura;
use App\Http\Middleware\RegistroAbierto;
use App\Http\Middleware\ResolverMunicipalidad;
use App\Http\Middleware\SinCache;
use App\Http\Middleware\SinIndexar;
use App\Http\Middleware\UsuarioActivo;
use App\Http\Responses\PaginaDeError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['web', 'auth', 'verified', 'rol:super_admin', 'contexto.global'])
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            Route::middleware(['web', 'auth', 'rol:postulante', 'contexto.acotado'])
                ->prefix('postulante')
                ->name('postulante.')
                ->group(base_path('routes/postulante.php'));

            // Al final: `/{municipalidad}` no debe capturar rutas de primer nivel.
            Route::middleware(['web', 'auth', 'municipalidad', 'rol:rrhh'])
                ->prefix('{municipalidad:slug}/rrhh')
                ->name('rrhh.')
                ->group(base_path('routes/rrhh.php'));

            // Postulación (R-82) y selección (R-90), antes del portal: su `/{municipalidad}/…`
            // no debe quedar tapado por las rutas públicas. Sin caché y leyendo del Primary (R-93).
            Route::middleware(['web', 'auth', 'verified', 'municipalidad', 'rol:postulante', 'sin.cache', 'leer.primary'])
                ->prefix('{municipalidad}/convocatorias/{convocatoria}/postulacion')
                ->where(['municipalidad' => '[a-z0-9-]{3,40}', 'convocatoria' => '[0-9]+'])
                ->name('postulacion.')
                ->group(base_path('routes/postulacion.php'));

            Route::middleware(['web', 'auth', 'municipalidad', 'rol:rrhh,evaluador', 'sin.cache', 'leer.primary'])
                ->prefix('{municipalidad:slug}/seleccion')
                ->name('seleccion.')
                ->group(base_path('routes/seleccion.php'));

            // Portal público (R-72): después de RRHH y sin el middleware `municipalidad` (R-70).
            Route::middleware('web')
                ->name('portal.')
                ->group(base_path('routes/portal.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);

        // Detrás de Cloudflare: IP del visitante y esquema, nunca el host reenviado (FR-007, R-48).
        // Los rangos de confianza se fijan en AppServiceProvider, cuando ya existe la configuración.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->alias([
            'usuario.activo' => UsuarioActivo::class,
            'doble.factor' => ExigirDobleFactor::class,
            'solo.lectura' => ModoSoloLectura::class,
            'sesion.inactividad' => ExpirarSesionPorInactividad::class,
            'rol' => EsRol::class,
            'municipalidad' => ResolverMunicipalidad::class,
            'contexto.global' => ContextoGlobalDeSuperAdmin::class,
            'contexto.acotado' => ContextoGlobal::class,
            'registro.abierto' => RegistroAbierto::class,
            'leer.primary' => LeerDelPrimary::class,
            'sin.cache' => SinCache::class,
            'sin.indexar' => SinIndexar::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ExpirarSesionPorInactividad::class,
            UsuarioActivo::class,
            ModoSoloLectura::class,
            ExigirDobleFactor::class,
            ContextoGlobal::class,
        ]);

        // auth → rol → contexto del tenant (o global declarado) → bindings: un ID hijo
        // ajeno da 404 y no ContextoDeTenantNoDefinidoException (R-02, FR-015).
        $middleware->prependToPriorityList(SubstituteBindings::class, EsRol::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolverMunicipalidad::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ContextoGlobalDeSuperAdmin::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ContextoGlobal::class);

        // Una cuenta desactivada se expulsa antes de comprobar el rol: si no, en una ruta de
        // otro rol recibiría 403 y conservaría la sesión (FR-009, SC-007).
        $middleware->prependToPriorityList(EsRol::class, UsuarioActivo::class);

        // El personal de una municipalidad de baja se rechaza antes del rol y del tenant de la
        // ruta: su estado se evalúa por su propio `tenant_id` (FR-004c).
        $middleware->prependToPriorityList(EsRol::class, ModoSoloLectura::class);

        // Igual con la sesión vencida por inactividad: se cierra antes de comprobar el rol (FR-014e).
        $middleware->prependToPriorityList(EsRol::class, ExpirarSesionPorInactividad::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 403, 404, 419, 429, 500 y 503 con el diseño de MuniCAS; recurso inexistente y recurso
        // ajeno: mismo código y mismo cuerpo (FR-015, SC-002). El JSON no cambia.
        $exceptions->respond(
            fn (Response $response, Throwable $e, Request $request): Response => PaginaDeError::renderizar($response, $e, $request),
        );
    })->create();
