<?php

use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Services\Auditor;
use App\Services\MunicipalidadActual;

test('con municipalidad actual usa su tenant_id y el actor autenticado', function () {
    $municipalidad = Municipalidad::factory()->create();
    $usuario = crearUsuarioGlobal();
    app(MunicipalidadActual::class)->establecer($municipalidad);

    $this->actingAs($usuario);
    app(Auditor::class)->registrar('municipalidad.suspendida', $municipalidad);

    $fila = Auditoria::query()->sole();

    expect($fila->tenant_id)->toBe($municipalidad->id)
        ->and($fila->actor_id)->toBe($usuario->id)
        ->and($fila->accion)->toBe('municipalidad.suspendida')
        ->and($fila->sujeto_id)->toBe($municipalidad->id);
});

test('en contexto global deriva el tenant del sujeto o usa el explícito', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    $auditor = app(Auditor::class);

    app(MunicipalidadActual::class)->sinAislamiento(function () use ($auditor, $municipalidad, $otra): void {
        $auditor->registrar('municipalidad.suspendida', $municipalidad);
        $auditor->registrar('usuario.desactivado', crearUsuarioGlobal(), tenantId: $otra->id);
        $auditor->registrar('plan.creado', null);
    });

    $tenants = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): array => Auditoria::query()->orderBy('id')->pluck('tenant_id')->all(),
    );

    expect($tenants)->toBe([$municipalidad->id, $otra->id, null]);
});

test('quita secretos y enmascara el DNI antes de insertar', function () {
    app(MunicipalidadActual::class)->sinAislamiento(function (): void {
        app(Auditor::class)->registrar('identidad.corregida', null, [
            'campo' => 'dni',
            'antes' => '12345678',
            'despues' => '87654321',
            'dni' => '12345678',
            'token' => 'secreto',
            'token_hash' => 'hash',
            'password' => 'clave',
            'two_factor_secret' => 'otp',
            'anidado' => ['dni' => '11112222', 'token' => 'x'],
        ]);
    });

    $detalle = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): array => Auditoria::query()->sole()->detalle ?? [],
    );

    expect($detalle)->toEqualCanonicalizing([
        'campo' => 'dni',
        'antes' => '****5678',
        'despues' => '****4321',
        'dni' => '****5678',
        'anidado' => ['dni' => '****2222'],
    ]);
});

test('el antes y después de una corrección que no es el DNI no se enmascara', function () {
    app(MunicipalidadActual::class)->sinAislamiento(function (): void {
        app(Auditor::class)->registrar('identidad.corregida', null, ['campo' => 'nombres', 'antes' => 'Ana', 'despues' => 'Anita']);
    });

    $detalle = app(MunicipalidadActual::class)->sinAislamiento(fn (): array => Auditoria::query()->sole()->detalle ?? []);

    expect($detalle['antes'])->toBe('Ana')->and($detalle['despues'])->toBe('Anita');
});
