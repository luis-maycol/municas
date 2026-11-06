<?php

use App\Contracts\PostulacionesDelPeriodo;
use App\Enums\EstadoSolicitud;
use App\Enums\PeriodoContratado;
use App\Enums\TipoMunicipalidad;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\SolicitudDemo;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

// Rojo esperado hasta T209: puerto PostulacionesDelPeriodo (T205), ResumenDePlataforma (T206),
// ResumenController y la ruta admin.inicio (T207) y la página admin/inicio.tsx (T209).

/**
 * Plataforma de prueba con cifras que se calculan a mano:
 * - activas: Básico mensual 29 000 (× 12 = 348 000), Estándar trimestral 120 000 (× 4 = 480 000)
 *   y Estándar anual 1 000 000 (× 1) ⇒ 1 828 000 céntimos al año;
 * - una suspendida y una de baja que no suman al ingreso ni a la distribución;
 * - el plan Provincial sin municipalidades activas.
 *
 * @return array{basico: Plan, estandar: Plan, provincial: Plan, carmen: Municipalidad}
 */
function plataformaDelResumen(): array
{
    $basico = Plan::factory()->conPrecios(29000, 83000, 290000)->create(['nombre' => 'Básico', 'orden' => 1]);
    $estandar = Plan::factory()->conPrecios(40000, 120000, 1000000)->create(['nombre' => 'Estándar', 'orden' => 2]);
    $provincial = Plan::factory()->conPrecios(90000, 260000, 2000000)->create(['nombre' => 'Provincial', 'orden' => 3]);

    $carmen = Municipalidad::factory()->for($basico)->create([
        'razon_social' => 'Municipalidad Distrital de Carmen Alto',
        'tipo' => TipoMunicipalidad::Distrital,
        'periodo' => PeriodoContratado::Mensual,
        'precio_pactado_centimos' => 29000,
    ]);
    Municipalidad::factory()->for($estandar)->create([
        'razon_social' => 'Municipalidad Provincial de Huamanga',
        'tipo' => TipoMunicipalidad::Provincial,
        'periodo' => PeriodoContratado::Trimestral,
        'precio_pactado_centimos' => 120000,
    ]);
    Municipalidad::factory()->for($estandar)->create([
        'razon_social' => 'Municipalidad Distrital de Jesús Nazareno',
        'tipo' => TipoMunicipalidad::Distrital,
        'periodo' => PeriodoContratado::Anual,
        'precio_pactado_centimos' => 1000000,
    ]);
    Municipalidad::factory()->suspendida()->for($basico)->create([
        'razon_social' => 'Municipalidad Distrital de Socos',
        'periodo' => PeriodoContratado::Mensual,
        'precio_pactado_centimos' => 29000,
    ]);
    Municipalidad::factory()->deBaja()->for($estandar)->create([
        'razon_social' => 'Municipalidad Distrital de Tambillo',
        'periodo' => PeriodoContratado::Anual,
        'precio_pactado_centimos' => 1000000,
    ]);

    crearUsuarioGlobal(User::factory()->rrhh($carmen)->conDobleFactor());
    crearUsuarioGlobal(User::factory()->evaluador($carmen));

    return ['basico' => $basico, 'estandar' => $estandar, 'provincial' => $provincial, 'carmen' => $carmen];
}

/**
 * Pendientes de cada tipo, con resueltas que no deben contarse: 2 correcciones, 1 eliminación,
 * 1 cambio de plan y 3 demos pendientes.
 */
function pendientesDelResumen(Municipalidad $carmen, Plan $destino): void
{
    $postulante = crearPostulante(null, ['dni' => '45678912', 'nombres' => 'María Quispe Huamán']);
    $otro = crearPostulante(null, ['dni' => '41234567', 'nombres' => 'José Pariona Ccahuana']);

    SolicitudCorreccionIdentidad::factory()->for($postulante)->create(['estado' => EstadoSolicitud::Pendiente]);
    SolicitudCorreccionIdentidad::factory()->for($otro)->create(['estado' => EstadoSolicitud::Pendiente]);
    SolicitudCorreccionIdentidad::factory()->for($otro)->create(['estado' => EstadoSolicitud::Rechazada]);
    SolicitudEliminacionCuenta::factory()->for($postulante)->create(['estado' => EstadoSolicitud::Pendiente]);
    SolicitudEliminacionCuenta::factory()->for($otro)->create(['estado' => EstadoSolicitud::Rechazada]);

    crearSolicitudCambioPlan($carmen, ['plan_solicitado_id' => $destino->id]);
    crearSolicitudCambioPlan($carmen, ['plan_solicitado_id' => $destino->id], fn ($f) => $f->rechazada(superAdminConDobleFactor()));

    SolicitudDemo::factory()->count(3)->create();
    SolicitudDemo::factory()->atendida()->create();
    SolicitudDemo::factory()->descartada()->create();
}

/**
 * Límites del mes calendario en hora de Lima que corresponden a `$ahora`, expresados en UTC.
 *
 * @return array{0: string, 1: string}
 */
function limitesDelMesEnLima(CarbonImmutable $ahora): array
{
    $inicio = $ahora->setTimezone('America/Lima')->startOfMonth();

    return [
        $inicio->utc()->format('Y-m-d H:i:s.u e'),
        $inicio->addMonth()->utc()->format('Y-m-d H:i:s.u e'),
    ];
}

test('el resumen envía los indicadores calculados a mano', function () {
    $plataforma = plataformaDelResumen();
    pendientesDelResumen($plataforma['carmen'], $plataforma['estandar']);

    $props = propsDeInertia($this->actingAs(superAdminConDobleFactor())->get(route('admin.inicio')));

    expect($props['indicadores'])->toBe([
        'activas' => 3,
        'suspendidas' => 1,
        'de_baja' => 1,
        'postulaciones_mes' => 0,
        'pendientes' => [
            'correcciones' => 2,
            'eliminaciones' => 1,
            'cambios_plan' => 1,
            'demos' => 3,
        ],
        'ingreso_anual_estimado_centimos' => 348000 + 480000 + 1000000,
        'distribucion' => [
            ['plan' => 'Básico', 'municipalidades' => 1],
            ['plan' => 'Estándar', 'municipalidades' => 2],
            ['plan' => 'Provincial', 'municipalidades' => 0],
        ],
    ]);
});

test('la tarjeta de municipalidades activas muestra debajo las suspendidas y las de baja', function () {
    $codigo = File::get(resource_path('js/pages/admin/inicio.tsx'));

    expect($codigo)->toContain('indicadores.suspendidas')
        ->and($codigo)->toContain('indicadores.de_baja');
});

test('las suspendidas y las de baja no suman al ingreso anual estimado', function () {
    $plan = Plan::factory()->conPrecios(29000, 83000, 290000)->create();
    Municipalidad::factory()->suspendida()->for($plan)->create(['periodo' => PeriodoContratado::Mensual, 'precio_pactado_centimos' => 29000]);
    Municipalidad::factory()->deBaja()->for($plan)->create(['periodo' => PeriodoContratado::Anual, 'precio_pactado_centimos' => 290000]);

    $props = propsDeInertia($this->actingAs(superAdminConDobleFactor())->get(route('admin.inicio')));

    expect($props['indicadores']['activas'])->toBe(0)
        ->and($props['indicadores']['suspendidas'])->toBe(1)
        ->and($props['indicadores']['de_baja'])->toBe(1)
        ->and($props['indicadores']['ingreso_anual_estimado_centimos'])->toBe(0)
        ->and($props['indicadores']['distribucion'])->toBe([['plan' => $plan->nombre, 'municipalidades' => 0]]);
});

test('las postulaciones del mes se piden al puerto con el mes calendario de Lima en UTC desde la hora de la BD', function () {
    $puerto = new class implements PostulacionesDelPeriodo
    {
        /** @var list<array{0: CarbonImmutable, 1: CarbonImmutable}> */
        public array $llamadas = [];

        public function contar(CarbonImmutable $desde, CarbonImmutable $hasta): int
        {
            $this->llamadas[] = [$desde, $hasta];

            return 57;
        }
    };
    $this->app->instance(PostulacionesDelPeriodo::class, $puerto);
    $reloj = app(RelojDeBaseDeDatos::class);

    $antes = limitesDelMesEnLima($reloj->ahora());
    $props = propsDeInertia($this->actingAs(superAdminConDobleFactor())->get(route('admin.inicio')));
    $despues = limitesDelMesEnLima($reloj->ahora());

    [$desde, $hasta] = $puerto->llamadas[0];
    $recibidos = [$desde->format('Y-m-d H:i:s.u e'), $hasta->format('Y-m-d H:i:s.u e')];

    expect($puerto->llamadas)->toHaveCount(1)
        ->and($props['indicadores']['postulaciones_mes'])->toBe(57)
        ->and($recibidos)->toBeIn([$antes, $despues])
        ->and($recibidos[0])->toEndWith('05:00:00.000000 UTC');
});

test('la tabla trae razón social, tipo, plan, periodo, estado, usuarios y convocatorias activas', function () {
    plataformaDelResumen();

    $filas = propsDeInertia($this->actingAs(superAdminConDobleFactor())->get(route('admin.inicio')))['municipalidades']['data'];

    expect(collect($filas)->pluck('razon_social')->all())->toBe([
        'Municipalidad Distrital de Carmen Alto',
        'Municipalidad Distrital de Jesús Nazareno',
        'Municipalidad Distrital de Socos',
        'Municipalidad Distrital de Tambillo',
        'Municipalidad Provincial de Huamanga',
    ])->and($filas[0])->toMatchArray([
        'razon_social' => 'Municipalidad Distrital de Carmen Alto',
        'tipo' => 'distrital',
        'tipo_etiqueta' => 'Distrital',
        'plan' => 'Básico',
        'periodo' => 'mensual',
        'periodo_etiqueta' => 'Mensual',
        'estado' => 'activa',
        'estado_etiqueta' => 'Activa',
        'usuarios' => 2,
        'convocatorias_activas' => 0,
    ])->and($filas[2])->toMatchArray(['estado' => 'suspendida', 'estado_etiqueta' => 'Suspendida', 'usuarios' => 0])
        ->and($filas[3])->toMatchArray(['estado' => 'de_baja', 'estado_etiqueta' => 'De baja']);
});

test('la tabla se pagina de 20 en 20', function () {
    Municipalidad::factory()->count(21)->create();

    $props = propsDeInertia($this->actingAs(superAdminConDobleFactor())->get(route('admin.inicio')));

    expect($props['municipalidades']['data'])->toHaveCount(20)
        ->and($props['municipalidades']['total'])->toBe(21);
});

test('la respuesta no contiene DNI, nombres ni correos de postulantes', function () {
    $plataforma = plataformaDelResumen();
    pendientesDelResumen($plataforma['carmen'], $plataforma['estandar']);
    $correos = consultarSinAislamiento(fn (): array => User::query()->where('rol', 'postulante')->pluck('email')->all());

    $contenido = $this->actingAs(superAdminConDobleFactor())->get(route('admin.inicio'))->assertOk()->getContent();

    expect($correos)->toHaveCount(2);

    foreach (['45678912', '41234567', 'María Quispe Huamán', 'José Pariona Ccahuana', ...$correos] as $dato) {
        expect($contenido)->not->toContain($dato)
            ->and($contenido)->not->toContain(json_encode($dato));
    }
});

test('RRHH, evaluador y postulante reciben 403 en /admin', function (string $tipoDeCuenta) {
    $municipalidad = Municipalidad::factory()->create();
    $usuario = match ($tipoDeCuenta) {
        'rrhh' => crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor()),
        'evaluador' => crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor()),
        'postulante' => crearPostulante()->user,
    };

    $this->actingAs($usuario)->get('/admin')->assertForbidden();
})->with(['rrhh', 'evaluador', 'postulante']);

test('cada lista enlazada desde un indicador pendiente responde 200 y solo trae pendientes', function () {
    $plataforma = plataformaDelResumen();
    pendientesDelResumen($plataforma['carmen'], $plataforma['estandar']);
    $superAdmin = superAdminConDobleFactor();

    $listas = [
        'correcciones' => [route('admin.correcciones.index'), 2],
        'eliminaciones' => [route('admin.eliminaciones.index'), 1],
        'cambios de plan' => [route('admin.cambios-plan.index', ['estado' => 'pendiente']), 1],
        'demos' => [route('admin.demos.index', ['estado' => 'pendiente']), 3],
    ];

    foreach ($listas as $nombre => [$url, $pendientes]) {
        $solicitudes = propsDeInertia($this->actingAs($superAdmin)->get($url))['solicitudes']['data'];

        expect($solicitudes)->toHaveCount($pendientes, "La lista de {$nombre} no trae solo las pendientes.")
            ->and(collect($solicitudes)->pluck('estado')->filter()->unique()->values()->all())->toBeIn([[], ['pendiente']]);
    }
});

test('la página enlaza cada indicador pendiente con las funciones de Wayfinder de su lista', function () {
    $pagina = resource_path('js/pages/admin/inicio.tsx');

    expect($pagina)->toBeFile();

    $codigo = File::get($pagina);

    foreach (['correcciones', 'eliminaciones', 'cambios-plan', 'demos'] as $lista) {
        expect($codigo)->toMatch('#import\s*\{[^}]*\bindex\b[^}]*\}\s*from\s*\'@/(routes|actions)/admin/'.preg_quote($lista, '#').'\'#');
    }

    expect(preg_match_all("/query:\s*\{\s*estado:\s*'pendiente'\s*\}/", $codigo))->toBeGreaterThanOrEqual(2)
        ->and($codigo)->not->toContain("'/admin")
        ->and($codigo)->not->toContain('"/admin')
        ->and($codigo)->not->toContain('`/admin');
});
