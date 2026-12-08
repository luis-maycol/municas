<?php

use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoDocumento;
use App\Enums\GrupoRequisito;
use App\Enums\Rol;
use App\Enums\TipoComunicado;
use App\Enums\TipoDocumento;
use App\Models\ComiteMiembro;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T336: CatalogoDeConvocatorias (T334) y PortalController@show (T336)
// (US3-3, US3-7; FR-031).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Props del detalle público de una convocatoria.
 *
 * @return array<string, mixed>
 */
function propsDelDetalle(Convocatoria $convocatoria, ?string $slug = null): array
{
    $slug ??= convocatoriaFresca($convocatoria)?->municipalidad->slug;

    return propsDelPortal(route('portal.convocatorias.show', [$slug, $convocatoria->id]));
}

/**
 * Convocatoria publicada y completa con dos puestos, requisitos en dos grupos, dos comunicados,
 * unas bases verificadas, un formato, unas bases reemplazadas y un documento pendiente.
 *
 * @return array{convocatoria: Convocatoria, municipalidad: Municipalidad}
 */
function convocatoriaConTodoParaElDetalle(): array
{
    $municipalidad = Municipalidad::factory()->create(['ubigeo' => '050101', 'razon_social' => 'Municipalidad Provincial de Huamanga']);
    $convocatoria = publicadaCompleta($municipalidad, ['codigo' => 'CAS N.° 004-2026-MPH', 'objeto' => 'Contratar personal para la Subgerencia de Obras.']);
    $ahora = horaDeLaBd();

    enContextoGlobal(function () use ($convocatoria, $ahora): void {
        $primero = $convocatoria->puestos()->firstOrFail();
        Requisito::factory()->de($primero)->create(['grupo' => GrupoRequisito::ExperienciaGeneral, 'descripcion' => 'Dos años en el sector público.', 'orden' => 1]);
        Requisito::factory()->de($primero)->create(['grupo' => GrupoRequisito::Formacion, 'descripcion' => 'Bachiller en Administración.', 'orden' => 2]);

        $segundo = Puesto::factory()->de($convocatoria)->create(['cargo' => 'Chofer', 'orden' => 2, 'plazas' => 2, 'remuneracion_centimos' => 180000]);
        Requisito::factory()->de($segundo)->create(['grupo' => GrupoRequisito::Formacion, 'descripcion' => 'Secundaria completa.']);

        Comunicado::factory()->de($convocatoria)->create(['titulo' => 'Segundo', 'publicado_en' => $ahora->subMinute()]);
        Comunicado::factory()->de($convocatoria)->create(['titulo' => 'Primero', 'tipo' => TipoComunicado::FeDeErratas, 'publicado_en' => $ahora->subHour()]);

        DocumentoConvocatoria::factory()->de($convocatoria)->create(['nombre' => 'Formato en revisión']);
        DocumentoConvocatoria::factory()->de($convocatoria)->verificado()->create(['nombre' => 'Bases anteriores', 'reemplazado_en' => $ahora->subDay()]);
    });

    documentoVerificado($convocatoria, TipoDocumento::FormatoDeclaracion, ['nombre' => 'Formato de declaración jurada']);

    return ['convocatoria' => convocatoriaFresca($convocatoria), 'municipalidad' => $municipalidad];
}

test('el detalle muestra la convocatoria con sus datos públicos, en la página portal/convocatoria', function () {
    ['convocatoria' => $convocatoria, 'municipalidad' => $municipalidad] = convocatoriaConTodoParaElDetalle();
    app(MunicipalidadActual::class)->limpiar();

    $this->get(route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('portal/convocatoria', false)
            ->where('convocatoria.codigo', 'CAS N.° 004-2026-MPH')
            ->where('convocatoria.objeto', 'Contratar personal para la Subgerencia de Obras.')
            ->where('convocatoria.estado_efectivo', 'publicada')
            ->where('convocatoria.estado_etiqueta', 'Publicada')
            ->where('convocatoria.municipalidad.slug', $municipalidad->slug)
            ->where('convocatoria.municipalidad.razon_social', 'Municipalidad Provincial de Huamanga')
            ->where('convocatoria.municipalidad.estado', 'activa')
            ->where('convocatoria.provincia.nombre', 'HUAMANGA')
            ->where('convocatoria.bonificaciones', ['discapacidad' => true, 'ffaa' => true])
            ->has('hora_servidor')
        );
});

test('los puestos llegan en orden con sus requisitos agrupados en el orden de los grupos', function () {
    ['convocatoria' => $convocatoria] = convocatoriaConTodoParaElDetalle();

    $puestos = propsDelDetalle($convocatoria)['convocatoria']['puestos'];

    expect(array_column($puestos, 'cargo'))->toBe(['Asistente administrativo', 'Chofer'])
        ->and(array_keys($puestos[1]))->toEqualCanonicalizing(['id', 'cargo', 'unidad_organica', 'plazas', 'remuneracion_centimos', 'lugar_prestacion', 'duracion_contrato', 'requisitos'])
        ->and($puestos[1]['plazas'])->toBe(2)
        ->and($puestos[1]['remuneracion_centimos'])->toBe(180000)
        ->and(array_column($puestos[0]['requisitos'], 'grupo'))->toBe(['formacion', 'experiencia_general'])
        ->and($puestos[0]['requisitos'][0]['etiqueta'])->toBe('Formación académica')
        ->and(array_column($puestos[0]['requisitos'][0]['items'], 'descripcion'))->toContain('Bachiller en Administración.')
        ->and($puestos[0]['requisitos'][1]['items'][0])->toHaveKeys(['id', 'descripcion']);
});

test('el cronograma trae las ocho etapas en orden, en UTC', function () {
    ['convocatoria' => $convocatoria] = convocatoriaConTodoParaElDetalle();

    $cronograma = propsDelDetalle($convocatoria)['convocatoria']['cronograma'];

    expect(array_column($cronograma, 'etapa'))->toBe(['difusion', 'postulacion', 'curricular', 'resultados_curriculares', 'reclamos', 'absolucion', 'entrevista', 'resultados_finales'])
        ->and($cronograma[1])->toBe([
            'etapa' => 'postulacion',
            'etiqueta' => 'Postulación',
            'inicio_en' => $convocatoria->postulacion_inicio_en?->toIso8601String(),
            'fin_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
        ])
        ->and($cronograma[3]['fin_en'])->toBeNull()
        ->and($cronograma[3]['inicio_en'])->toBe($convocatoria->resultados_curriculares_en?->toIso8601String());
});

test('los comunicados llegan en orden cronológico con su tipo', function () {
    ['convocatoria' => $convocatoria] = convocatoriaConTodoParaElDetalle();

    $comunicados = propsDelDetalle($convocatoria)['convocatoria']['comunicados'];

    expect(array_column($comunicados, 'titulo'))->toBe(['Primero', 'Segundo'])
        ->and($comunicados[0]['tipo'])->toBe('fe_de_erratas')
        ->and($comunicados[0]['tipo_etiqueta'])->toBe('Fe de erratas')
        ->and(array_keys($comunicados[0]))->toEqualCanonicalizing(['id', 'tipo', 'tipo_etiqueta', 'titulo', 'texto', 'publicado_en', 'documento']);
});

test('solo se ofrecen las bases y formatos verificados y vigentes, con su enlace de descarga', function () {
    ['convocatoria' => $convocatoria, 'municipalidad' => $municipalidad] = convocatoriaConTodoParaElDetalle();

    $documentos = propsDelDetalle($convocatoria)['convocatoria']['documentos'];
    $bases = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()
        ->where('convocatoria_id', $convocatoria->id)->where('tipo', TipoDocumento::Bases)->whereNull('reemplazado_en')->firstOrFail());

    expect(array_column($documentos, 'nombre'))->toBe(['Bases de la convocatoria', 'Formato de declaración jurada'])
        ->and($documentos[0])->toBe([
            'id' => $bases->id,
            'nombre' => 'Bases de la convocatoria',
            'tipo' => 'bases',
            'tipo_etiqueta' => TipoDocumento::Bases->etiqueta(),
            'tamano_bytes' => $bases->tamano_bytes,
            'url' => route('portal.documentos.show', [$municipalidad->slug, $convocatoria->id, $bases->id], false),
        ]);
});

test('un comunicado con documento verificado ofrece su descarga', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $adjunto = documentoVerificado($convocatoria, TipoDocumento::AdjuntoComunicado, ['nombre' => 'Anexo del comunicado']);
    enContextoGlobal(fn () => Comunicado::factory()->de($convocatoria)->create(['documento_id' => $adjunto->id]));

    $comunicado = propsDelDetalle($convocatoria)['convocatoria']['comunicados'][0];

    expect($comunicado['documento'])->toBe([
        'id' => $adjunto->id,
        'nombre' => 'Anexo del comunicado',
        'tamano_bytes' => $adjunto->tamano_bytes,
        'url' => route('portal.documentos.show', [$municipalidad->slug, $convocatoria->id, $adjunto->id], false),
    ]);
});

test('el detalle no expone el comité, la versión, las claves de almacenamiento ni documentos pendientes', function () {
    ['convocatoria' => $convocatoria] = convocatoriaConTodoParaElDetalle();
    $miembro = enContextoGlobal(fn (): ComiteMiembro => ComiteMiembro::query()->where('convocatoria_id', $convocatoria->id)->where('cargo', CargoComite::Presidente)->firstOrFail());
    $presidente = enContextoGlobal(fn (): User => User::query()->findOrFail($miembro->user_id));
    $claves = enContextoGlobal(fn (): array => DocumentoConvocatoria::query()->where('convocatoria_id', $convocatoria->id)->pluck('clave')->all());

    $props = propsDelDetalle($convocatoria);
    $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect(array_keys($props['convocatoria']))->not->toContain('version')
        ->and(array_keys($props['convocatoria']))->not->toContain('comite')
        ->and($json)->not->toContain($presidente->name)
        ->and($json)->not->toContain($miembro->resolucion_numero)
        ->and($json)->not->toContain('Formato en revisión')
        ->and($json)->not->toContain('Bases anteriores')
        ->and($json)->not->toContain('tenants/');

    foreach ($claves as $clave) {
        expect($json)->not->toContain($clave);
    }
});

test('el estado del detalle es el efectivo según la hora de la BD', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, plazosDePostulacion($ahora->subDays(2), $ahora->subSecond(), $ahora->addDay()));

    expect(propsDelDetalle($convocatoria)['convocatoria']['estado_efectivo'])->toBe('cerrada');
});

test('el detalle de una municipalidad suspendida o de baja lleva su estado para el aviso', function (string $estado) {
    $municipalidad = Municipalidad::factory()->{$estado}()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad);

    $municipalidadDelDetalle = propsDelDetalle($convocatoria)['convocatoria']['municipalidad'];

    expect($municipalidadDelDetalle['estado'])->toBe($municipalidad->estado->value)
        ->and($municipalidadDelDetalle['estado_etiqueta'])->toBe($municipalidad->estado->etiqueta());
})->with(['suspendida', 'deBaja']);

test('responde 404 para un borrador, otra municipalidad o un ID inexistente', function (Closure $direccion) {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    $publicada = convocatoriaDelPortal($municipalidad);
    $borrador = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Borrador);
    app(MunicipalidadActual::class)->limpiar();

    $this->get($direccion($municipalidad, $otra, $publicada, $borrador))->assertNotFound();
})->with([
    'borrador' => [fn (Municipalidad $m, Municipalidad $o, Convocatoria $p, Convocatoria $b) => route('portal.convocatorias.show', [$m->slug, $b->id])],
    'slug de otra municipalidad' => [fn (Municipalidad $m, Municipalidad $o, Convocatoria $p, Convocatoria $b) => route('portal.convocatorias.show', [$o->slug, $p->id])],
    'slug inexistente' => [fn (Municipalidad $m, Municipalidad $o, Convocatoria $p, Convocatoria $b) => route('portal.convocatorias.show', ['no-existe', $p->id])],
    'ID inexistente' => [fn (Municipalidad $m, Municipalidad $o, Convocatoria $p, Convocatoria $b) => route('portal.convocatorias.show', [$m->slug, $p->id + 1000])],
]);

test('el 404 de un borrador es idéntico al de un ID inexistente', function () {
    $municipalidad = Municipalidad::factory()->create();
    $borrador = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Borrador);
    app(MunicipalidadActual::class)->limpiar();

    $delBorrador = $this->get(route('portal.convocatorias.show', [$municipalidad->slug, $borrador->id]));
    $inexistente = $this->get(route('portal.convocatorias.show', [$municipalidad->slug, $borrador->id + 1000]));

    expect($delBorrador->status())->toBe(404)
        ->and($delBorrador->viewData('page')['props'])->toEqual($inexistente->viewData('page')['props'])
        ->and($delBorrador->viewData('page')['component'])->toBe($inexistente->viewData('page')['component']);
});

test('un documento rechazado no aparece en el detalle', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    enContextoGlobal(fn () => DocumentoConvocatoria::factory()->de($convocatoria)->create([
        'tipo' => TipoDocumento::FormatoDeclaracion,
        'nombre' => 'Formato rechazado',
        'estado' => EstadoDocumento::Rechazado,
        'motivo_rechazo' => 'El archivo no es un PDF.',
    ]));

    expect(array_column(propsDelDetalle($convocatoria)['convocatoria']['documentos'], 'nombre'))->toBe(['Bases de la convocatoria']);
});

test('con un postulante en sesión el detalle dice si ya tiene postulación, fuera de la caché del catálogo (T404, R-93)', function () {
    config(['municas.cache_convocatorias' => true]);
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante(datos: ['dni' => '12345678']);
    $otro = crearPostulante();
    $postulacion = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de(puestoDe($convocatoria))->create(['postulante_id' => $postulante->id]));
    $url = route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]);

    app(MunicipalidadActual::class)->limpiar();
    $conPostulacion = propsDeInertia($this->actingAs($postulante->user)->get($url));
    $sinPostulacion = propsDeInertia($this->actingAs($otro->user)->get($url));
    auth()->logout();
    $sinSesion = propsDelPortal($url);
    $enCache = json_encode(Cache::get('portal-convocatorias:'.basename(base_path()).':detalle:'.$convocatoria->id));

    expect($conPostulacion['mi_postulacion'])->toBe(['estado' => 'borrador'])
        ->and($sinPostulacion['mi_postulacion'])->toBeNull()
        ->and($sinSesion['mi_postulacion'])->toBeNull()
        ->and($enCache)->not->toBe('null')
        ->and($enCache)->not->toContain('mi_postulacion')
        ->and($enCache)->not->toContain($postulacion->codigo)
        ->and($enCache)->not->toContain('12345678');
});

test('el detalle expone tiene_resultados y se invalida al publicar los resultados de la curricular (FR-025, R-106)', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad);
    $rrhh = miembroDelPanel($convocatoria, Rol::Rrhh, CargoComite::Presidente);
    [$acta] = convocatoriaConActa($convocatoria, $rrhh);

    expect(propsDelDetalle($convocatoria)['convocatoria']['tiene_resultados'])->toBeFalse()
        ->and(Cache::get('portal-convocatorias:'.basename(base_path()).':detalle:'.$convocatoria->id))->not->toBeNull();

    publicarCurricular($convocatoria, $rrhh, $acta);

    expect(propsDelDetalle($convocatoria)['convocatoria']['tiene_resultados'])->toBeTrue();
});

test('una convocatoria sin publicaciones no ofrece resultados y el escaneo del acta no es un documento del detalle', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad);
    documentoVerificado($convocatoria, TipoDocumento::ActaFirmada, ['nombre' => 'Acta firmada']);
    documentoVerificado($convocatoria, TipoDocumento::Bases, ['nombre' => 'Bases']);

    $detalle = propsDelDetalle($convocatoria)['convocatoria'];

    expect($detalle['tiene_resultados'])->toBeFalse()
        ->and(collect($detalle['documentos'])->pluck('tipo')->all())->toBe(['bases']);
});
