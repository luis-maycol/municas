<?php

use App\Models\Auditoria;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T222: etiquetas de la 002 y precios en soles en la auditoría.

/**
 * Registro de plataforma (tenant nulo) del Súper Admin, creado sin aislamiento.
 *
 * @param  array<string, mixed>|null  $detalle
 */
function auditoriaDePlataforma(User $actor, string $accion, ?array $detalle = null): Auditoria
{
    return consultarSinAislamiento(fn (): Auditoria => Auditoria::factory()->create([
        'tenant_id' => null,
        'actor_id' => $actor->id,
        'accion' => $accion,
        'detalle' => $detalle,
    ]));
}

/**
 * Registros de la página de auditoría del Súper Admin, por id.
 *
 * @return array<int, array<string, mixed>>
 */
function registrosDeAuditoriaPorId(User $superAdmin): array
{
    $registros = test()->actingAs($superAdmin)
        ->get(route('admin.auditoria.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('admin/auditoria/index'))
        ->viewData('page')['props']['registros']['data'];

    return collect($registros)->keyBy('id')->all();
}

test('las acciones de la 002 se muestran en español', function () {
    $superAdmin = superAdminConDobleFactor();
    $esperadas = [
        'plan.eliminado' => 'Plan eliminado',
        'municipalidad.plan_cambiado' => 'Plan de la municipalidad cambiado',
        'demo.recibida' => 'Solicitud de demo recibida',
        'demo.atendida' => 'Solicitud de demo atendida',
        'demo.descartada' => 'Solicitud de demo descartada',
        'demo.anonimizada' => 'Solicitud de demo anonimizada',
        'demo.anonimizacion_programada' => 'Anonimización programada de solicitudes de demo',
        'cambio_plan.solicitado' => 'Cambio de plan solicitado',
        'cambio_plan.retirado' => 'Solicitud de cambio de plan retirada',
        'cambio_plan.aprobado' => 'Cambio de plan aprobado',
        'cambio_plan.rechazado' => 'Cambio de plan rechazado',
    ];
    $ids = collect($esperadas)->map(fn (string $etiqueta, string $accion): int => auditoriaDePlataforma($superAdmin, $accion)->id);

    $registros = registrosDeAuditoriaPorId($superAdmin);

    foreach ($esperadas as $accion => $etiqueta) {
        expect($registros[$ids[$accion]]['accion'])->toBe($etiqueta);
    }
});

test('los campos nuevos de un plan llevan etiqueta y los precios van en soles, nunca version ni recomendado_unico', function () {
    $superAdmin = superAdminConDobleFactor();
    $registro = auditoriaDePlataforma($superAdmin, 'plan.actualizado', [
        'antes' => [
            'descripcion' => 'Distritales con varias áreas que convocan.',
            'precio_mensual_centimos' => 59000,
            'precio_trimestral_centimos' => 168000,
            'precio_anual_centimos' => 590000,
            'visible' => true,
            'recomendado' => false,
            'orden' => 2,
            'version' => 3,
            'recomendado_unico' => null,
        ],
        'despues' => [
            'descripcion' => 'Distritales medianos.',
            'precio_mensual_centimos' => 60000,
            'precio_trimestral_centimos' => 168050,
            'precio_anual_centimos' => 1190000,
            'visible' => false,
            'recomendado' => true,
            'orden' => 5,
            'version' => 4,
            'recomendado_unico' => 1,
        ],
    ]);

    $cambios = registrosDeAuditoriaPorId($superAdmin)[$registro->id]['cambios'];

    expect($cambios)->toBe([
        ['campo' => 'Descripción', 'antes' => 'Distritales con varias áreas que convocan.', 'despues' => 'Distritales medianos.'],
        ['campo' => 'Precio mensual', 'antes' => 'S/ 590.00', 'despues' => 'S/ 600.00'],
        ['campo' => 'Precio trimestral', 'antes' => 'S/ 1,680.00', 'despues' => 'S/ 1,680.50'],
        ['campo' => 'Precio anual', 'antes' => 'S/ 5,900.00', 'despues' => 'S/ 11,900.00'],
        ['campo' => 'Visible al público', 'antes' => true, 'despues' => false],
        ['campo' => 'Recomendado', 'antes' => false, 'despues' => true],
        ['campo' => 'Orden', 'antes' => 2, 'despues' => 5],
    ])
        ->and(collect($cambios)->pluck('campo')->implode(' '))->not->toContain('ersi')
        ->and(collect($cambios)->pluck('campo')->implode(' '))->not->toContain('recomendado_unico');
});

test('el cambio de plan de una municipalidad muestra periodo y precios en soles, también en el alta', function () {
    $superAdmin = superAdminConDobleFactor();
    $alta = auditoriaDePlataforma($superAdmin, 'municipalidad.plan_cambiado', [
        'origen' => 'alta',
        'antes' => null,
        'despues' => ['plan_id' => 1, 'periodo' => 'anual', 'precio_pactado_centimos' => 590000],
    ]);
    $edicion = auditoriaDePlataforma($superAdmin, 'municipalidad.plan_cambiado', [
        'origen' => 'edicion',
        'antes' => ['plan_id' => 1, 'periodo' => 'anual', 'precio_pactado_centimos' => 590000],
        'despues' => ['plan_id' => 1, 'periodo' => 'trimestral', 'precio_pactado_centimos' => 168000],
    ]);
    $aprobado = auditoriaDePlataforma($superAdmin, 'cambio_plan.aprobado', [
        'solicitud_id' => 7,
        'antes' => ['plan_id' => 1, 'periodo' => 'anual', 'precio_aplicado_centimos' => null],
        'despues' => ['plan_id' => 1, 'periodo' => 'mensual', 'precio_aplicado_centimos' => 168050],
    ]);

    $registros = registrosDeAuditoriaPorId($superAdmin);

    expect($registros[$alta->id]['cambios'])->toBe([
        ['campo' => 'Periodo', 'antes' => null, 'despues' => 'anual'],
        ['campo' => 'Precio pactado', 'antes' => null, 'despues' => 'S/ 5,900.00'],
    ])
        ->and($registros[$edicion->id]['cambios'])->toBe([
            ['campo' => 'Periodo', 'antes' => 'anual', 'despues' => 'trimestral'],
            ['campo' => 'Precio pactado', 'antes' => 'S/ 5,900.00', 'despues' => 'S/ 1,680.00'],
        ])
        ->and($registros[$aprobado->id]['cambios'])->toBe([
            ['campo' => 'Periodo', 'antes' => 'anual', 'despues' => 'mensual'],
            ['campo' => 'Precio aplicado', 'antes' => null, 'despues' => 'S/ 1,680.50'],
        ]);
});
