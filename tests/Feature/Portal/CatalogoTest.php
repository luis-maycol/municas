<?php

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\CatalogoDeConvocatorias;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;

// Rojo esperado hasta T336: CatalogoDeConvocatorias (T334), las rutas públicas y PortalController
// (T336) (US3-1, US3-2, US3-5, US3-6; FR-029, FR-030, FR-037).

/**
 * Convocatorias de la página del catálogo, en el orden en que llegan.
 *
 * @param  array<string, string>  $consulta
 * @return list<array<string, mixed>>
 */
function convocatoriasDelCatalogo(array $consulta = []): array
{
    return propsDelPortal(route('portal.index', $consulta))['convocatorias']['data'];
}

/**
 * Códigos de las convocatorias del catálogo, en orden.
 *
 * @param  array<string, string>  $consulta
 * @return list<string>
 */
function codigosDelCatalogo(array $consulta = []): array
{
    return array_column(convocatoriasDelCatalogo($consulta), 'codigo');
}

test('el catálogo muestra sin sesión las convocatorias que no son borrador de todas las municipalidades', function () {
    [$huamanga, $lima] = Municipalidad::factory()->count(2)->create();
    convocatoriaDelPortal($huamanga, EstadoConvocatoria::Borrador, ['codigo' => 'CAS 001-BORRADOR']);
    convocatoriaDelPortal($huamanga, EstadoConvocatoria::Publicada, ['codigo' => 'CAS 002-H']);
    convocatoriaDelPortal($lima, EstadoConvocatoria::Cancelada, ['codigo' => 'CAS 003-L']);
    convocatoriaDelPortal($lima, EstadoConvocatoria::Finalizada, ['codigo' => 'CAS 004-L']);

    $codigos = codigosDelCatalogo();

    expect($codigos)->toEqualCanonicalizing(['CAS 002-H', 'CAS 003-L', 'CAS 004-L'])
        ->and($codigos)->not->toContain('CAS 001-BORRADOR');
});

test('cada tarjeta trae solo los datos públicos de FR-029', function () {
    $municipalidad = Municipalidad::factory()->create(['ubigeo' => '050101', 'razon_social' => 'Municipalidad Provincial de Huamanga']);
    $convocatoria = convocatoriaDelPortal($municipalidad, cargos: ['Asistente administrativo', 'Chofer']);

    $tarjeta = convocatoriasDelCatalogo()[0];

    expect(array_keys($tarjeta))->toEqualCanonicalizing([
        'id', 'codigo', 'municipalidad', 'provincia', 'cargos', 'estado_efectivo', 'estado_etiqueta',
        'postulacion_inicio_en', 'postulacion_cierre_en',
    ])
        ->and($tarjeta['id'])->toBe($convocatoria->id)
        ->and($tarjeta['municipalidad'])->toBe([
            'slug' => $municipalidad->slug,
            'razon_social' => 'Municipalidad Provincial de Huamanga',
            'logo_url' => null,
            'estado' => 'activa',
            'estado_etiqueta' => 'Activa',
        ])
        ->and($tarjeta['provincia'])->toBe(['codigo' => '0501', 'nombre' => 'HUAMANGA'])
        ->and($tarjeta['cargos'])->toBe(['Asistente administrativo', 'Chofer'])
        ->and($tarjeta['estado_efectivo'])->toBe('publicada')
        ->and($tarjeta['postulacion_cierre_en'])->toBe($convocatoria->postulacion_cierre_en?->toIso8601String());
});

test('el orden por defecto es en postulación por cierre, luego publicadas por inicio y luego el resto por publicación', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();

    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, ['codigo' => 'POSTULACION-LEJANA', ...plazosDePostulacion($ahora->subDay(), $ahora->addDays(5))]);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, ['codigo' => 'POSTULACION-PROXIMA', ...plazosDePostulacion($ahora->subDay(), $ahora->addDays(2))]);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'PUBLICADA-LEJANA', ...plazosDePostulacion($ahora->addDays(10), $ahora->addDays(15))]);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'PUBLICADA-PROXIMA', ...plazosDePostulacion($ahora->addDays(3), $ahora->addDays(8))]);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cerrada, ['codigo' => 'CERRADA', 'publicada_en' => $ahora->subDays(20), ...plazosDePostulacion($ahora->subDays(10), $ahora->subDays(5), $ahora->addDays(5))]);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Finalizada, ['codigo' => 'FINALIZADA', 'publicada_en' => $ahora->subDays(10), ...plazosDePostulacion($ahora->subDays(9), $ahora->subDays(8))]);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cancelada, ['codigo' => 'CANCELADA', 'publicada_en' => $ahora->subDays(30), ...plazosDePostulacion($ahora->addDays(1), $ahora->addDays(6))]);

    expect(codigosDelCatalogo())->toBe([
        'POSTULACION-PROXIMA',
        'POSTULACION-LEJANA',
        'PUBLICADA-PROXIMA',
        'PUBLICADA-LEJANA',
        'FINALIZADA',
        'CERRADA',
        'CANCELADA',
    ]);
});

test('el estado se muestra con la hora de la BD aunque el comando de transiciones no haya corrido', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, ['codigo' => 'YA-CERRO', ...plazosDePostulacion($ahora->subDays(3), $ahora->subMinute(), $ahora->addDays(2))]);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'YA-ABRIO', ...plazosDePostulacion($ahora->subHour(), $ahora->addDays(2))]);

    $estados = array_column(convocatoriasDelCatalogo(), 'estado_efectivo', 'codigo');

    expect($estados)->toBe(['YA-ABRIO' => 'en_postulacion', 'YA-CERRO' => 'cerrada'])
        ->and(codigosDelCatalogo(['estado' => 'cerrada']))->toBe(['YA-CERRO'])
        ->and(codigosDelCatalogo(['estado' => 'en_postulacion']))->toBe(['YA-ABRIO']);
});

test('el estado de la caché del portal se recalcula con la hora de la BD aunque el comando de transiciones no haya corrido', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, ['codigo' => 'POR-CERRAR', ...plazosDePostulacion($ahora->subDay(), $ahora->addHour(), $ahora->addDays(3))]);
    $enElListado = fn (string $url): array => array_column(propsDelPortal($url)['convocatorias']['data'], 'estado_efectivo', 'codigo');
    $indice = route('portal.index');
    $deLaMunicipalidad = route('portal.municipalidad', $municipalidad->slug);

    expect($enElListado($indice))->toBe(['POR-CERRAR' => 'en_postulacion'])
        ->and($enElListado($deLaMunicipalidad))->toBe(['POR-CERRAR' => 'en_postulacion']);

    // Un cambio sin invalidar no se ve: lo que sigue sale de la caché.
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['codigo' => 'SIN-INVALIDAR']));
    app()->instance(RelojDeBaseDeDatos::class, new class($ahora->addHours(2)) extends RelojDeBaseDeDatos
    {
        public function __construct(private readonly CarbonImmutable $fija) {}

        public function ahora(): CarbonImmutable
        {
            return $this->fija;
        }
    });

    expect($enElListado($indice))->toBe(['POR-CERRAR' => 'cerrada'])
        ->and($enElListado($deLaMunicipalidad))->toBe(['POR-CERRAR' => 'cerrada'])
        ->and(propsDelPortal(route('portal.index', ['estado' => 'en_postulacion']))['convocatorias']['data'])->toBe([]);
});

test('los filtros de municipalidad, provincia, estado y cargo se combinan', function () {
    $huamanga = Municipalidad::factory()->create(['ubigeo' => '050101']);
    $lima = Municipalidad::factory()->create(['ubigeo' => '150101']);
    $ahora = horaDeLaBd();
    $abierta = plazosDePostulacion($ahora->subDay(), $ahora->addDays(4));

    convocatoriaDelPortal($huamanga, EstadoConvocatoria::Publicada, ['codigo' => 'H-PUBLICADA'], ['Técnico en informática']);
    convocatoriaDelPortal($huamanga, EstadoConvocatoria::EnPostulacion, ['codigo' => 'H-ASISTENTE', ...$abierta], ['Asistente administrativo']);
    convocatoriaDelPortal($huamanga, EstadoConvocatoria::EnPostulacion, ['codigo' => 'H-TECNICO', ...$abierta], ['Chofer', 'Técnico en informática']);
    convocatoriaDelPortal($lima, EstadoConvocatoria::EnPostulacion, ['codigo' => 'L-TECNICO', ...$abierta], ['Técnico en informática']);

    expect(codigosDelCatalogo(['municipalidad' => $huamanga->slug, 'estado' => 'en_postulacion', 'cargo' => 'tecnico']))->toBe(['H-TECNICO'])
        ->and(codigosDelCatalogo(['provincia' => '1501', 'cargo' => 'TÉCNICO']))->toBe(['L-TECNICO'])
        ->and(codigosDelCatalogo(['provincia' => '0501']))->toEqualCanonicalizing(['H-PUBLICADA', 'H-ASISTENTE', 'H-TECNICO'])
        ->and(codigosDelCatalogo(['cargo' => 'informática']))->toEqualCanonicalizing(['H-PUBLICADA', 'H-TECNICO', 'L-TECNICO'])
        ->and(codigosDelCatalogo(['municipalidad' => $lima->slug, 'cargo' => 'chofer']))->toBe([]);
});

test('los filtros aplicados vuelven en las props y viajan en los enlaces de paginación', function () {
    $municipalidad = Municipalidad::factory()->create(['ubigeo' => '050101']);
    foreach (range(1, 21) as $numero) {
        convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => sprintf('CAS %03d', $numero)]);
    }

    $props = propsDelPortal(route('portal.index', ['provincia' => '0501', 'cargo' => 'asistente']));

    expect($props['filtros'])->toBe(['municipalidad' => null, 'provincia' => '0501', 'estado' => null, 'cargo' => 'asistente'])
        ->and($props['convocatorias']['data'])->toHaveCount(20)
        ->and($props['convocatorias']['per_page'])->toBe(20)
        ->and($props['convocatorias']['total'])->toBe(21)
        ->and($props['convocatorias']['next_page_url'])->toContain('provincia=0501')->toContain('cargo=asistente')->toContain('page=2')
        ->and(convocatoriasDelCatalogo(['provincia' => '0501', 'page' => '2']))->toHaveCount(1);
});

test('un estado de filtro que no existe en el portal se ignora', function () {
    $municipalidad = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Borrador, ['codigo' => 'BORRADOR']);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'PUBLICADA']);

    $props = propsDelPortal(route('portal.index', ['estado' => 'borrador']));

    expect($props['filtros']['estado'])->toBeNull()
        ->and(array_column($props['convocatorias']['data'], 'codigo'))->toBe(['PUBLICADA']);
});

test('las opciones de filtro solo traen municipalidades y provincias con convocatorias, y los estados públicos', function () {
    $huamanga = Municipalidad::factory()->create(['ubigeo' => '050101', 'razon_social' => 'Municipalidad Provincial de Huamanga']);
    $soloBorrador = Municipalidad::factory()->create(['ubigeo' => '150101']);
    convocatoriaDelPortal($huamanga);
    convocatoriaDelPortal($soloBorrador, EstadoConvocatoria::Borrador);

    $opciones = propsDelPortal(route('portal.index'))['opciones'];

    expect($opciones['municipalidades'])->toBe([['slug' => $huamanga->slug, 'razon_social' => 'Municipalidad Provincial de Huamanga']])
        ->and($opciones['provincias'])->toBe([['codigo' => '0501', 'nombre' => 'HUAMANGA']])
        ->and(array_column($opciones['estados'], 'valor'))->toBe(['publicada', 'en_postulacion', 'cerrada', 'en_evaluacion', 'finalizada', 'desierta', 'cancelada']);
});

test('una convocatoria de una municipalidad suspendida o de baja sigue visible con el estado de la municipalidad', function (string $estado) {
    $municipalidad = Municipalidad::factory()->{$estado}()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS AVISO']);

    $tarjeta = convocatoriasDelCatalogo()[0];

    expect($tarjeta['codigo'])->toBe('CAS AVISO')
        ->and($tarjeta['municipalidad']['estado'])->toBe($municipalidad->estado->value)
        ->and($tarjeta['municipalidad']['estado_etiqueta'])->toBe($municipalidad->estado->etiqueta());
})->with(['suspendida', 'deBaja']);

test('los textos libres llegan como texto y la página no inserta su HTML', function () {
    $municipalidad = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, [], ['<script>alert("x")</script> Asistente']);
    app(MunicipalidadActual::class)->limpiar();

    $respuesta = $this->get(route('portal.index'));

    expect(propsDeInertia($respuesta)['convocatorias']['data'][0]['cargos'])->toBe(['<script>alert("x")</script> Asistente']);
    $respuesta->assertDontSee('<script>alert("x")</script>', false);
});

test('un RRHH de otra municipalidad ve el catálogo como cualquier visitante', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS AJENA']);
    $rrhhDeOtra = rrhhDeConvocatorias($otra);

    $this->actingAs($rrhhDeOtra);

    expect(codigosDelCatalogo())->toBe(['CAS AJENA']);
});

test('el catálogo envía la hora del servidor con milisegundos', function () {
    $antes = horaDeLaBd();

    $hora = propsDelPortal(route('portal.index'))['hora_servidor'];

    expect($hora)->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/')
        ->and(CarbonImmutable::parse($hora)->greaterThanOrEqualTo($antes->startOfSecond()))->toBeTrue();
});

test('un evaluador o un postulante también ven el catálogo', function (Closure $cuenta) {
    convocatoriaDelPortal(Municipalidad::factory()->create(), EstadoConvocatoria::Publicada, ['codigo' => 'CAS VISIBLE']);

    $this->actingAs($cuenta());

    expect(codigosDelCatalogo())->toBe(['CAS VISIBLE']);
})->with([
    'evaluador' => [fn () => crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create())->conDobleFactor())],
    'postulante' => [fn () => crearPostulante()->user],
]);

test('el servicio del catálogo devuelve tiene_resultados en el detalle', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad);
    $ahora = app(RelojDeBaseDeDatos::class)->ahora();

    $detalle = app(CatalogoDeConvocatorias::class)->detalle($municipalidad->slug, $convocatoria->id, $ahora);

    expect($detalle['tiene_resultados'])->toBeFalse();
});
