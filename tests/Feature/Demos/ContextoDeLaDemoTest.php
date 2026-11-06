<?php

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\SolicitudDemo;
use App\Services\MunicipalidadActual;

// R-32: en POST /demo solo la auditoría de demo.recibida corre en sinAislamiento().

test('durante POST /demo, fuera de la auditoría, una consulta a un modelo con tenant falla cerrado', function () {
    $observado = ['al_crear_la_solicitud' => null, 'al_auditar' => null];

    SolicitudDemo::created(function () use (&$observado): void {
        try {
            Invitacion::query()->count();
            $observado['al_crear_la_solicitud'] = 'consultó sin contexto';
        } catch (ContextoDeTenantNoDefinidoException) {
            $observado['al_crear_la_solicitud'] = 'falló cerrado';
        }
    });

    Auditoria::creating(function () use (&$observado): void {
        $observado['al_auditar'] = app(MunicipalidadActual::class)->enContextoGlobal();
    });

    $this->post(route('demo.store'), datosDeDemo())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    expect($observado)->toBe(['al_crear_la_solicitud' => 'falló cerrado', 'al_auditar' => true])
        ->and(app(MunicipalidadActual::class)->enContextoGlobal())->toBeFalse()
        ->and(fn () => Invitacion::query()->count())->toThrow(ContextoDeTenantNoDefinidoException::class);
});
