<?php

namespace App\Http\Middleware;

use App\Enums\Rol;
use App\Services\MunicipalidadActual;
use App\Services\UsoDeAlmacenamiento;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $municipalidad = $request->user()?->esPersonal() ? $request->user()->municipalidad : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'municipalidadSlug' => $municipalidad?->slug,
            // Aviso de solo lectura en app-shell cuando la municipalidad está suspendida (FR-004).
            'municipalidadEstado' => $municipalidad?->estado->value,
            // Aviso del 80 % y del 100 % del almacenamiento del plan, solo para RRHH y en las
            // páginas de su municipalidad; se evalúa al responder, con los bytes en caché (R-92).
            'avisoAlmacenamiento' => $municipalidad !== null && $request->user()->rol === Rol::Rrhh
                ? fn (): ?int => app(MunicipalidadActual::class)->id() === $municipalidad->id
                    ? app(UsoDeAlmacenamiento::class)->aviso($municipalidad)
                    : null
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
