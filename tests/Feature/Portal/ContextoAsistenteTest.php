<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\GrupoRequisito;
use App\Models\Comunicado;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T606: ContextoDelAsistente (T605) y la ruta portal.asistente.contexto
// (T606) (FR-020, FR-021, R-122, contracts/asistente §1).

/**
 * Pide el contexto como lo hace el Worker: sin sesión, sin cookies y sin pedir JSON.
 *
 * @param  array<string, mixed>  $consulta
 */
function pedirContexto(array $consulta = []): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->get(route('portal.asistente.contexto', $consulta));
}

/**
 * @param  array<string, mixed>  $consulta
 * @return array<string, mixed>
 */
function contextoDelAsistente(array $consulta = []): array
{
    return pedirContexto($consulta)->assertOk()->json();
}

/**
 * La convocatoria del contexto con ese código.
 *
 * @param  array<string, mixed>  $contexto
 * @return array<string, mixed>|null
 */
function convocatoriaDelContexto(array $contexto, string $codigo): ?array
{
    return collect($contexto['convocatorias'])->firstWhere('codigo', $codigo);
}

/**
 * Instante UTC de un día y hora de Lima, a `$dias` de hoy según la hora de la BD.
 */
function enLima(int $dias, int $hora, int $minuto = 0): CarbonImmutable
{
    return horaDeLaBd()->setTimezone('America/Lima')->addDays($dias)->setTime($hora, $minuto)->utc();
}

test('sin sesión responde JSON público, cacheable y sin indexar, sin emitir cookies', function () {
    convocatoriaDelPortal(Municipalidad::factory()->create(), EstadoConvocatoria::Publicada);

    $respuesta = pedirContexto()->assertOk();

    expect($respuesta->headers->get('Content-Type'))->toContain('application/json')
        ->and($respuesta->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($respuesta->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=300')
        ->and($respuesta->headers->getCookies())->toBe([])
        ->and($respuesta->headers->has('Set-Cookie'))->toBeFalse();
});

test('tiene lo mismo que el catálogo público: sin borradores, con canceladas, concluidas y municipalidades suspendidas, cada una con su estado', function () {
    $activa = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Carmen Alto']);
    $suspendida = Municipalidad::factory()->suspendida()->create(['razon_social' => 'Municipalidad Distrital de Jesús Nazareno']);
    $ahora = horaDeLaBd();
    convocatoriaDelPortal($activa, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-001-2026', ...plazosDePostulacion($ahora->subDay(), $ahora->addDay())]);
    convocatoriaDelPortal($activa, EstadoConvocatoria::Cancelada, ['codigo' => 'CAS-002-2026']);
    convocatoriaDelPortal($activa, EstadoConvocatoria::Finalizada, ['codigo' => 'CAS-003-2026']);
    convocatoriaDelPortal($activa, EstadoConvocatoria::Desierta, ['codigo' => 'CAS-004-2026']);
    convocatoriaDelPortal($activa, EstadoConvocatoria::Borrador, ['codigo' => 'CAS-BORRADOR']);
    $deLaSuspendida = convocatoriaDelPortal($suspendida, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-010-2026']);

    $contexto = contextoDelAsistente();

    expect(array_column($contexto['convocatorias'], 'codigo'))
        ->toEqualCanonicalizing(['CAS-001-2026', 'CAS-002-2026', 'CAS-003-2026', 'CAS-004-2026', 'CAS-010-2026'])
        ->and(convocatoriaDelContexto($contexto, 'CAS-001-2026')['estado'])->toBe('En postulación')
        ->and(convocatoriaDelContexto($contexto, 'CAS-002-2026')['estado'])->toBe('Cancelada')
        ->and(convocatoriaDelContexto($contexto, 'CAS-003-2026')['estado'])->toBe('Finalizada')
        ->and(convocatoriaDelContexto($contexto, 'CAS-004-2026')['estado'])->toBe('Desierta')
        ->and(convocatoriaDelContexto($contexto, 'CAS-010-2026'))->toMatchArray([
            'municipalidad' => 'Municipalidad Distrital de Jesús Nazareno',
            'municipalidad_slug' => $suspendida->slug,
            'municipalidad_estado' => 'Suspendida',
            'url' => route('portal.convocatorias.show', [$suspendida->slug, $deLaSuspendida->id]),
        ])
        ->and(convocatoriaDelContexto($contexto, 'CAS-010-2026')['url'])->toStartWith(config('app.url'));

    $municipalidades = collect($contexto['municipalidades'])->keyBy('slug');

    expect($municipalidades->keys()->all())->toEqualCanonicalizing([$activa->slug, $suspendida->slug])
        ->and($municipalidades[$activa->slug])->toMatchArray(['nombre' => 'Municipalidad Distrital de Carmen Alto', 'estado' => 'Activa', 'aviso' => null, 'url' => route('portal.municipalidad', $activa->slug)])
        ->and($municipalidades[$suspendida->slug]['estado'])->toBe('Suspendida')
        ->and($municipalidades[$suspendida->slug]['aviso'])->toContain('no recibe postulaciones nuevas');

    foreach ($contexto['convocatorias'] as $convocatoria) {
        expect($convocatoria)->not->toHaveKey('puestos');
    }
});

test('sin parámetros es un índice compacto con el tope configurado, primero las que reciben postulaciones', function () {
    config(['municas.asistente_max_convocatorias' => 1]);
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-FUTURA']);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, ['codigo' => 'CAS-ABIERTA', ...plazosDePostulacion($ahora->subDay(), $ahora->addDay())]);

    expect(array_column(contextoDelAsistente()['convocatorias'], 'codigo'))->toBe(['CAS-ABIERTA']);
});

test('con municipalidad trae solo sus convocatorias, 10 como máximo, con sus puestos', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();

    foreach (range(1, 11) as $numero) {
        convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => sprintf('CAS-%03d', $numero)]);
    }

    convocatoriaDelPortal($otra, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-AJENA']);

    $contexto = contextoDelAsistente(['municipalidad' => $municipalidad->slug]);

    expect($contexto['convocatorias'])->toHaveCount(10)
        ->and(array_unique(array_column($contexto['convocatorias'], 'municipalidad_slug')))->toBe([$municipalidad->slug])
        ->and(array_column($contexto['municipalidades'], 'slug'))->toBe([$municipalidad->slug]);

    foreach ($contexto['convocatorias'] as $convocatoria) {
        expect($convocatoria['puestos'])->toHaveCount(1);
    }
});

test('con convocatoria trae su detalle: puestos con requisitos agrupados, plazas, remuneración y lugar', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-005-2026', 'objeto' => 'Contratar un asistente para la Subgerencia de Obras.'], ['Asistente administrativo']);
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-006-2026']);
    $puesto = puestoDe($convocatoria);
    enContextoGlobal(fn () => $puesto->forceFill(['plazas' => 2, 'remuneracion_centimos' => 250000, 'lugar_prestacion' => 'Sede central'])->save());
    enContextoGlobal(fn () => $puesto->requisitos()->delete());
    agregarRequisito($puesto, GrupoRequisito::Formacion, 'Bachiller en Administración');
    agregarRequisito($puesto, GrupoRequisito::ExperienciaGeneral, 'Dos años en el sector público');

    $contexto = contextoDelAsistente(['municipalidad' => $municipalidad->slug, 'convocatoria' => $convocatoria->id]);

    expect(array_column($contexto['convocatorias'], 'codigo'))->toBe(['CAS-005-2026'])
        ->and($contexto['convocatorias'][0]['objeto'])->toBe('Contratar un asistente para la Subgerencia de Obras.')
        ->and($contexto['convocatorias'][0]['puestos'])->toBe([[
            'cargo' => 'Asistente administrativo',
            'plazas' => 2,
            'remuneracion' => 'S/ 2,500.00',
            'lugar' => 'Sede central',
            'requisitos' => [
                ['grupo' => GrupoRequisito::Formacion->etiqueta(), 'items' => ['Bachiller en Administración']],
                ['grupo' => GrupoRequisito::ExperienciaGeneral->etiqueta(), 'items' => ['Dos años en el sector público']],
            ],
        ]])
        ->and(array_column(contextoDelAsistente(['convocatoria' => $convocatoria->id])['convocatorias'], 'codigo'))->toBe(['CAS-005-2026']);
});

test('una convocatoria de otra municipalidad junto con municipalidad no trae su detalle', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-PROPIA']);
    $ajena = convocatoriaDelPortal($otra, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-AJENA']);

    $contexto = contextoDelAsistente(['municipalidad' => $municipalidad->slug, 'convocatoria' => $ajena->id]);

    expect(array_column($contexto['convocatorias'], 'codigo'))->toBe(['CAS-PROPIA']);
});

test('las fechas del cronograma y de los comunicados van en hora de Lima', function () {
    $municipalidad = Municipalidad::factory()->create();
    $inicio = enLima(10, 8);
    $cierre = enLima(15, 0);
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-007-2026', ...plazosDePostulacion($inicio, $cierre, enLima(16, 8))]);
    $publicado = enLima(-1, 9, 30);
    enContextoGlobal(fn () => Comunicado::factory()->de($convocatoria)->create(['titulo' => 'Fe de erratas', 'publicado_en' => $publicado]));

    $contexto = contextoDelAsistente(['municipalidad' => $municipalidad->slug, 'convocatoria' => $convocatoria->id]);
    $deLaConvocatoria = $contexto['convocatorias'][0];
    $lima = fn (CarbonImmutable $instante): string => $instante->setTimezone('America/Lima')->format('d/m/Y H:i');

    expect($contexto['generado_en'])->toMatch('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2} \(hora de Lima\)$/')
        ->and($contexto['zona_horaria'])->toBe('America/Lima')
        ->and($deLaConvocatoria['cronograma'])->toContain([
            'etapa' => 'Postulación',
            'inicio' => $lima($inicio),
            'fin' => $lima($cierre->subMinute()),
        ])
        ->and($lima($cierre->subMinute()))->toEndWith('23:59')
        ->and($deLaConvocatoria['comunicados'])->toBe([['titulo' => 'Fe de erratas', 'fecha' => $lima($publicado)]]);
});

test('lleva las preguntas frecuentes y las bonificaciones de ley', function () {
    $municipalidad = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-008-2026', 'bonificacion_discapacidad' => true, 'bonificacion_ffaa' => false]);

    $contexto = contextoDelAsistente();

    expect($contexto['preguntas_frecuentes'])->not->toBeEmpty()
        ->and(array_keys($contexto['preguntas_frecuentes'][0]))->toBe(['pregunta', 'respuesta'])
        ->and($contexto['bonificaciones_de_ley'])->toBe([
            ['nombre' => 'Persona con discapacidad', 'porcentaje' => 15, 'norma' => 'Ley 29973'],
            ['nombre' => 'Licenciado de las Fuerzas Armadas', 'porcentaje' => 10, 'norma' => 'Ley 29248'],
        ])
        ->and(convocatoriaDelContexto($contexto, 'CAS-008-2026')['bonificaciones'])->toBe(['Persona con discapacidad']);
});

test('la pregunta frecuente del cierre remite al cronograma de cada convocatoria, sin una hora fija', function () {
    $preguntas = collect(contextoDelAsistente()['preguntas_frecuentes']);
    $delCierre = $preguntas->firstWhere('pregunta', '¿Hasta qué hora puedo postular el último día?');

    expect($delCierre['respuesta'] ?? null)->toBe('La postulación cierra en la fecha y hora que indica el cronograma de cada convocatoria, en hora de Lima. Vale la hora del servidor de MuniCAS, no la de tu celular, así que no esperes al último minuto.')
        ->and($preguntas->pluck('respuesta')->implode(' '))->not->toContain('23:59');
});

test('no contiene datos de postulantes, del comité ni de evaluaciones', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad, ['codigo' => 'CAS-009-2026']);
    $postulacion = postulacionEnviadaEn(puestoDe($convocatoria), ['dni' => '45678912', 'nombres' => 'María Quispe Huamán', 'celular' => '987654321']);
    enContextoGlobal(fn () => Evaluacion::factory()->de($postulacion)->noApta('Observación reservada del comité')->create());
    $miembro = miembroVigenteDelComite($convocatoria);

    $textos = [
        json_encode(contextoDelAsistente(), JSON_UNESCAPED_UNICODE),
        json_encode(contextoDelAsistente(['municipalidad' => $municipalidad->slug]), JSON_UNESCAPED_UNICODE),
        json_encode(contextoDelAsistente(['municipalidad' => $municipalidad->slug, 'convocatoria' => $convocatoria->id]), JSON_UNESCAPED_UNICODE),
    ];

    foreach ($textos as $texto) {
        expect($texto)->toContain('CAS-009-2026')
            ->not->toContain('45678912')
            ->not->toContain('María Quispe Huamán')
            ->not->toContain('987654321')
            ->not->toContain('Observación reservada del comité')
            ->not->toContain($miembro->name)
            ->not->toContain($miembro->email);
    }
});

test('un parámetro inválido responde 422', function (array $consulta) {
    pedirContexto($consulta)->assertStatus(422);
})->with([
    'municipalidad con espacios y mayúsculas' => [['municipalidad' => 'NO VALIDO']],
    'municipalidad corta' => [['municipalidad' => 'ab']],
    'convocatoria no numérica' => [['convocatoria' => 'abc']],
    'convocatoria cero' => [['convocatoria' => '0']],
]);

test('una segunda llamada se sirve de la caché sin consultar las convocatorias', function () {
    $municipalidad = Municipalidad::factory()->create();
    convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, ['codigo' => 'CAS-011-2026']);
    $primera = contextoDelAsistente(['municipalidad' => $municipalidad->slug]);

    $consultas = 0;
    DB::listen(function (QueryExecuted $consulta) use (&$consultas): void {
        if (str_contains($consulta->sql, '`convocatorias`')) {
            $consultas++;
        }
    });

    $segunda = contextoDelAsistente(['municipalidad' => $municipalidad->slug]);

    expect($consultas)->toBe(0)
        ->and($segunda)->toBe($primera);
});
