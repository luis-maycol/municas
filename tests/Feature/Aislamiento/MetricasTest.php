<?php

use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Services\LimitesDelPlan;
use App\Services\MetricasDeUso;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Municipalidad con un almacenamiento conocido y el mismo uso que cuenta LimitesDelPlan: 2
 * cuentas activas y 1 invitación pendiente vigente (3), más lo que no cuenta: 1 desactivada y
 * las invitaciones usada, reemplazada y vencida.
 */
function municipalidadConUso(): Municipalidad
{
    $plan = Plan::factory()->create(['max_usuarios' => 10, 'max_convocatorias_activas' => 3, 'max_almacenamiento_mb' => 1024]);
    $municipalidad = Municipalidad::factory()->for($plan)->create();
    crearUsuarioGlobal(User::factory()->rrhh($municipalidad));
    // Feature 005 (R-92): el almacenamiento se suma de los archivos verificados.
    ocuparAlmacenamiento($municipalidad, 5_242_880);
    crearUsuarioGlobal(User::factory()->evaluador($municipalidad));
    crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->desactivado());

    app(MunicipalidadActual::class)->sinAislamiento(function () use ($municipalidad): void {
        Invitacion::factory()->create(['tenant_id' => $municipalidad->id]);
        Invitacion::factory()->usada()->create(['tenant_id' => $municipalidad->id]);
        Invitacion::factory()->reemplazada()->create(['tenant_id' => $municipalidad->id]);
        $vencida = Invitacion::factory()->create(['tenant_id' => $municipalidad->id]);
        DB::update('UPDATE invitaciones SET vence_en = CURRENT_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE id = ?', [$vencida->id]);
    });

    return $municipalidad;
}

test('la cifra de usuarios es la misma de LimitesDelPlan, con su desglose', function () {
    $municipalidad = municipalidadConUso();

    $metricas = consultarSinAislamiento(fn (): array => app(MetricasDeUso::class)->porMunicipalidad($municipalidad));
    $limite = consultarSinAislamiento(fn (): array => app(LimitesDelPlan::class)->resumenDeUsuarios($municipalidad));

    expect($metricas['usuarios'])->toBe(3)
        ->and($metricas['usuarios'])->toBe($limite['en_uso'])
        ->and($metricas['usuarios_activos'])->toBe(2)
        ->and($metricas['invitaciones_pendientes'])->toBe(1);
});

test('/admin/metricas muestra usuarios, convocatorias activas y almacenamiento frente al plan', function () {
    $municipalidad = municipalidadConUso();

    $this->actingAs(superAdminConDobleFactor())
        ->get('/admin/metricas')
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/metricas/index')
            ->has('municipalidades.data', 1)
            ->where('municipalidades.data.0.razon_social', $municipalidad->razon_social)
            ->where('municipalidades.data.0.metricas.usuarios', 3)
            ->where('municipalidades.data.0.metricas.usuarios_activos', 2)
            ->where('municipalidades.data.0.metricas.invitaciones_pendientes', 1)
            ->where('municipalidades.data.0.metricas.convocatorias_activas', 0)
            ->where('municipalidades.data.0.metricas.almacenamiento_bytes', 5_242_880)
            ->where('municipalidades.data.0.metricas.plan.max_usuarios', 10)
            ->where('municipalidades.data.0.metricas.plan.max_convocatorias_activas', 3)
            ->where('municipalidades.data.0.metricas.plan.max_almacenamiento_mb', 1024));
});

test('el detalle de la municipalidad muestra las mismas métricas agregadas', function () {
    $municipalidad = municipalidadConUso();

    $this->actingAs(superAdminConDobleFactor())
        ->get("/admin/municipalidades/{$municipalidad->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/municipalidades/show')
            ->where('metricas.usuarios', 3)
            ->where('metricas.usuarios_activos', 2)
            ->where('metricas.invitaciones_pendientes', 1)
            ->where('metricas.convocatorias_activas', 0)
            ->where('metricas.almacenamiento_bytes', 5_242_880)
            ->where('metricas.plan.nombre', $municipalidad->plan->nombre)
            ->where('metricas.plan.max_almacenamiento_mb', 1024));
});

test('las métricas de una municipalidad no cuentan el personal de otra', function () {
    $municipalidad = municipalidadConUso();
    $otra = Municipalidad::factory()->create();
    crearUsuarioGlobal(User::factory()->rrhh($otra));

    $this->actingAs(superAdminConDobleFactor())
        ->get("/admin/municipalidades/{$otra->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('metricas.usuarios', 1)
            ->where('metricas.almacenamiento_bytes', 0));

    expect(consultarSinAislamiento(fn (): array => app(MetricasDeUso::class)->porMunicipalidad($municipalidad->fresh()))['almacenamiento_bytes'])->toBe(5_242_880);
});

test('el JSON de las páginas de métricas no contiene DNI, nombres ni correos de postulantes', function () {
    $municipalidad = municipalidadConUso();
    $postulante = crearPostulante(
        User::factory()->state(['email' => 'maria.quispe@correo.pe']),
        ['dni' => '45678912', 'nombres' => 'María Quispe Huamán'],
    );
    $superAdmin = superAdminConDobleFactor();

    foreach (['/admin/metricas', "/admin/municipalidades/{$municipalidad->slug}"] as $ruta) {
        $contenido = $this->actingAs($superAdmin)->get($ruta)->assertOk()->getContent();

        expect($contenido)->not->toContain($postulante->dni)
            ->not->toContain('María Quispe Huamán')
            ->not->toContain(e('María Quispe Huamán'))
            ->not->toContain('maria.quispe@correo.pe');
    }
});

test('no existe ninguna ruta bajo /admin con expediente en su URI o nombre', function () {
    $rutasDeAdmin = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($ruta): bool => Str::startsWith($ruta->uri(), 'admin'));

    $conExpediente = $rutasDeAdmin
        ->filter(fn ($ruta): bool => Str::contains(Str::lower($ruta->uri().' '.($ruta->getName() ?? '')), 'expediente'))
        ->map(fn ($ruta): string => $ruta->uri())
        ->values()
        ->all();

    expect($rutasDeAdmin->map(fn ($ruta): string => $ruta->uri())->all())->toContain('admin/metricas')
        ->and($conExpediente)->toBe([]);
});

test('solo el Súper Admin consulta las métricas', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());

    $this->actingAs($rrhh)->get('/admin/metricas')->assertForbidden();
});
