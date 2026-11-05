<?php

use App\Models\Auditoria;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\SolicitudDemo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Envía la demo pública desde su propia IP (el límite es de 3 por hora por IP y por correo)
 * y devuelve la solicitud guardada, leída sin aislamiento.
 *
 * @param  array<string, string>  $datos
 */
function demoRecibidaDesde(string $ip, array $datos): SolicitudDemo
{
    test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(route('demo.store'), datosDeDemo($datos))
        ->assertSessionHasNoErrors();

    return consultarSinAislamiento(fn (): SolicitudDemo => SolicitudDemo::query()->where('correo', $datos['correo'])->sole());
}

test('ninguna auditoría de los flujos de la 002 guarda nombres, correos, celulares ni textos libres', function () {
    Notification::fake();
    $superAdmin = crearUsuarioGlobal(User::factory()->superAdmin()->conDobleFactor()->state([
        'name' => 'Gertrudis Superadmin Ccorahua',
        'email' => 'gertrudis.ccorahua@municas.test',
    ]));

    $prohibidos = [
        'Gertrudis Superadmin Ccorahua',
        'gertrudis.ccorahua@municas.test',
    ];

    // Planes: creado, actualizado y eliminado.
    $this->actingAs($superAdmin)
        ->post(route('admin.planes.store'), [
            'nombre' => 'Plan Efímero',
            'max_convocatorias_activas' => '2',
            'max_usuarios' => '3',
            'max_almacenamiento_mb' => '1024',
            ...camposNuevosDePlan(),
            'visible' => '1',
            'orden' => '7',
        ])
        ->assertSessionHasNoErrors();
    $efimero = Plan::query()->where('nombre', 'Plan Efímero')->sole();
    $this->actingAs($superAdmin)
        ->patch(route('admin.planes.update', $efimero), [
            'nombre' => 'Plan Efímero',
            'max_convocatorias_activas' => '2',
            'max_usuarios' => '3',
            'max_almacenamiento_mb' => '1024',
            ...camposNuevosDePlan($efimero),
            'precio_anual' => '12000',
            'orden' => '8',
        ])
        ->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)->delete(route('admin.planes.destroy', $efimero))->assertSessionHasNoErrors();

    // Demos: recibida, atendida con nota, descartada, anonimizada a mano y por el comando.
    app('auth')->forgetGuards();
    $demos = [];
    foreach (['atender', 'descartar', 'anonimizar', 'programada'] as $indice => $destino) {
        $datos = [
            'nombre' => "Eustaquia Demo{$indice} Pariona",
            'cargo' => "Subgerenta Demo{$indice} de Personal",
            'correo' => "eustaquia.demo{$indice}@municipio-reconocible.gob.pe",
            'celular' => "98765432{$indice}",
            'mensaje' => "Mensaje reconocible número {$indice} para la demo.",
        ];
        $prohibidos = [...$prohibidos, ...array_values($datos)];
        $demos[$destino] = demoRecibidaDesde("203.0.113.{$indice}", $datos);
    }

    $nota = 'Nota reconocible: se agendó la demo con la subgerenta.';
    $prohibidos[] = $nota;
    $this->actingAs($superAdmin)
        ->patch(route('admin.demos.update', $demos['atender']), ['decision' => 'atender', 'nota' => $nota])
        ->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)
        ->patch(route('admin.demos.update', $demos['descartar']), ['decision' => 'descartar'])
        ->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)
        ->post(route('admin.demos.anonimizar', $demos['anonimizar']))
        ->assertSessionHasNoErrors();
    DB::update('UPDATE solicitudes_demo SET recibida_en = CURRENT_TIMESTAMP(6) - INTERVAL 12 MONTH - INTERVAL 1 SECOND WHERE id = ?', [$demos['programada']->id]);
    $this->artisan('municas:anonimizar-demos')->assertSuccessful();

    // Plan de la municipalidad cambiado por edición directa del Súper Admin.
    $basico = planDeCambio('Básico');
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar']);
    $provincial = Plan::factory()->conPrecios(119000, 339000, 1190000)->create(['nombre' => 'Provincial']);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    $prohibidos = [...$prohibidos, $rrhh->name, $rrhh->email];

    $this->actingAs($superAdmin)
        ->patch(route('admin.municipalidades.update', $municipalidad), [
            'razon_social' => $municipalidad->razon_social,
            'ruc' => $municipalidad->ruc,
            'ubigeo' => $municipalidad->ubigeo,
            'tipo' => $municipalidad->tipo->value,
            'plan_id' => $basico->id,
            'periodo' => 'trimestral',
        ])
        ->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    // Cambios de plan: solicitado, retirado, rechazado con observación y aprobado.
    $solicitar = function (Plan $plan, string $comentario) use ($rrhh, $municipalidad): SolicitudCambioPlan {
        $this->actingAs($rrhh)
            ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $plan->id, 'periodo' => 'anual', 'comentario' => $comentario])
            ->assertSessionHasNoErrors();
        app('auth')->forgetGuards();

        return consultarSinAislamiento(fn (): SolicitudCambioPlan => SolicitudCambioPlan::query()->where('estado', 'pendiente')->sole());
    };
    $comentarios = [
        'Comentario reconocible uno: crecimos en áreas usuarias.',
        'Comentario reconocible dos: necesitamos más evaluadores.',
        'Comentario reconocible tres: pasamos a provincial.',
    ];
    $observacion = 'Observación reconocible: el presupuesto no alcanza este año.';
    $prohibidos = [...$prohibidos, ...$comentarios, $observacion];

    $retirada = $solicitar($estandar, $comentarios[0]);
    $this->actingAs($rrhh)->post(route('rrhh.plan.solicitudes.retirar', [$municipalidad, $retirada->id]))->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    $rechazada = $solicitar($estandar, $comentarios[1]);
    $this->actingAs($superAdmin)
        ->patch(route('admin.cambios-plan.update', $rechazada->id), ['decision' => 'rechazar', 'observacion' => $observacion])
        ->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    $aprobada = $solicitar($provincial, $comentarios[2]);
    $this->actingAs($superAdmin)
        ->patch(route('admin.cambios-plan.update', $aprobada->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 1190000])
        ->assertSessionHasNoErrors();

    $auditorias = consultarSinAislamiento(fn (): array => Auditoria::query()->orderBy('id')->get()->all());

    expect(collect($auditorias)->pluck('accion')->unique()->sort()->values()->all())->toContain(
        'plan.creado',
        'plan.actualizado',
        'plan.eliminado',
        'demo.recibida',
        'demo.atendida',
        'demo.descartada',
        'demo.anonimizada',
        'demo.anonimizacion_programada',
        'municipalidad.plan_cambiado',
        'cambio_plan.solicitado',
        'cambio_plan.retirado',
        'cambio_plan.rechazado',
        'cambio_plan.aprobado',
    );

    foreach ($auditorias as $auditoria) {
        $texto = mb_strtolower((string) json_encode($auditoria->detalle, JSON_UNESCAPED_UNICODE));

        foreach ($prohibidos as $dato) {
            expect(str_contains($texto, mb_strtolower($dato)))->toBeFalse("{$auditoria->accion} guarda «{$dato}»");
        }
    }
});
