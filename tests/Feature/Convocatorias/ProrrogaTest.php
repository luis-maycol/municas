<?php

use App\Actions\Convocatorias\CambiarEtapasPosteriores;
use App\Actions\Convocatorias\CancelarConvocatoria;
use App\Actions\Convocatorias\ConfirmarSubidaDeDocumento;
use App\Actions\Convocatorias\CopiarConvocatoria;
use App\Actions\Convocatorias\CrearConvocatoria;
use App\Actions\Convocatorias\EditarConvocatoria;
use App\Actions\Convocatorias\EliminarBorrador;
use App\Actions\Convocatorias\GuardaDeConvocatoria;
use App\Actions\Convocatorias\GuardarComite;
use App\Actions\Convocatorias\GuardarCronograma;
use App\Actions\Convocatorias\GuardarEvaluacion;
use App\Actions\Convocatorias\GuardarPuesto;
use App\Actions\Convocatorias\IniciarSubidaDeDocumento;
use App\Actions\Convocatorias\OrdenarPuestos;
use App\Actions\Convocatorias\PublicarComunicado;
use App\Actions\Convocatorias\PublicarConvocatoria;
use App\Actions\Convocatorias\QuitarDocumento;
use App\Actions\Convocatorias\QuitarPuesto;
use App\Actions\Convocatorias\ReemplazarMiembroComite;
use App\Actions\Convocatorias\RegistrarProrroga;
use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\GrupoRequisito;
use App\Enums\TipoComunicado;
use App\Enums\TipoDocumento;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Prorroga;
use App\Models\User;
use App\Services\CronogramaDeLima;
use App\Services\MunicipalidadActual;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T345: prórroga (T342, T344) y la marca de suspensión que habilita la
// reapertura (T345) (US4-3 a US4-5; FR-022 a FR-024, SC-007, R-66, R-74).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Convocatoria completa en postulación según la hora de la BD: empezó ayer y cierra en unos
 * días, con el resto del cronograma después.
 *
 * @param  array<string, mixed>  $atributos
 */
function enPostulacionCompleta(Municipalidad $municipalidad, array $atributos = []): Convocatoria
{
    $convocatoria = borradorCompleto($municipalidad, [], horaDeLaBd()->subDays(16));

    enContextoGlobal(fn () => $convocatoria->forceFill([
        'estado' => EstadoConvocatoria::EnPostulacion,
        'publicada_en' => horaDeLaBd()->subDays(16),
        ...$atributos,
    ])->save());

    return convocatoriaFresca($convocatoria);
}

/**
 * Convocatoria efectivamente cerrada: la postulación terminó hace un día y la evaluación
 * curricular empieza mañana. Con `$afectada`, la municipalidad estuvo suspendida durante la
 * postulación (R-74).
 */
function cerradaParaReabrir(Municipalidad $municipalidad, bool $afectada = true, ?CarbonImmutable $curricular = null): Convocatoria
{
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cerrada, plazosDePostulacion($ahora->subDays(6), $ahora->subDay(), $curricular ?? $ahora->addDay()));

    enContextoGlobal(fn () => $convocatoria->forceFill(['afectada_por_suspension' => $afectada])->save());

    return convocatoriaFresca($convocatoria);
}

function sustentoDeProrroga(Convocatoria $convocatoria): DocumentoConvocatoria
{
    return documentoVerificado($convocatoria, TipoDocumento::SustentoProrroga, ['nombre' => 'Resolución de prórroga']);
}

/**
 * Formulario de la prórroga: el cierre nuevo `$dias` después del vigente y las etapas
 * posteriores corridas lo mismo, como las muestra el formulario (hora de Lima, fines con el
 * último minuto incluido).
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeProrroga(Convocatoria $convocatoria, DocumentoConvocatoria $sustento, int $dias = 2, array $cambios = []): array
{
    $cronograma = app(CronogramaDeLima::class);
    $datos = [
        'cierre_nuevo' => $cronograma->paraFormulario('postulacion_cierre_en', $convocatoria->postulacion_cierre_en?->addDays($dias)),
        'motivo' => 'Se amplía el plazo por la caída del servicio eléctrico en la provincia.',
        'documento_id' => $sustento->id,
        'version' => $convocatoria->version,
    ];

    foreach (Convocatoria::POSTERIORES_AL_CIERRE as $campo) {
        $instante = $convocatoria->getAttribute($campo);
        $datos[$campo] = $instante instanceof CarbonImmutable ? $cronograma->paraFormulario($campo, $instante->addDays($dias)) : null;
    }

    return [...$datos, ...$cambios];
}

function prorrogar(Municipalidad $municipalidad, Convocatoria $convocatoria, array $datos): TestResponse
{
    return test()->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.prorrogas.store', [$municipalidad, $convocatoria]), $datos);
}

test('una prórroga válida mueve el cierre y las etapas posteriores, y publica su comunicado', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);
    $cierreAnterior = $convocatoria->postulacion_cierre_en;

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]));

    $actual = convocatoriaFresca($convocatoria);

    expect($actual?->postulacion_cierre_en?->toIso8601String())->toBe($cierreAnterior?->addDays(2)->toIso8601String())
        ->and($actual?->curricular_inicio_en?->toIso8601String())->toBe($convocatoria->curricular_inicio_en?->addDays(2)->toIso8601String())
        ->and($actual?->resultados_finales_en?->toIso8601String())->toBe($convocatoria->resultados_finales_en?->addDays(2)->toIso8601String())
        ->and($actual?->postulacion_inicio_en?->toIso8601String())->toBe($convocatoria->postulacion_inicio_en?->toIso8601String())
        ->and($actual?->estado)->toBe(EstadoConvocatoria::EnPostulacion)
        ->and($actual?->version)->toBe($convocatoria->version + 1);

    $comunicado = enContextoGlobal(fn (): Comunicado => Comunicado::query()->where('convocatoria_id', $convocatoria->id)->sole());
    $formato = app(CronogramaDeLima::class);

    expect($comunicado->tipo)->toBe(TipoComunicado::Prorroga)
        ->and($comunicado->documento_id)->toBe($sustento->id)
        ->and($comunicado->texto)->toContain($formato->finDePlazo($cierreAnterior))
        ->and($comunicado->texto)->toContain($formato->finDePlazo($actual?->postulacion_cierre_en))
        ->and($comunicado->texto)->toContain('hasta las 23:59:59')
        ->and($comunicado->texto)->toContain('Se amplía el plazo por la caída del servicio eléctrico en la provincia.');

    $prorroga = enContextoGlobal(fn (): Prorroga => Prorroga::query()->where('convocatoria_id', $convocatoria->id)->sole());

    expect($prorroga->tenant_id)->toBe($municipalidad->id)
        ->and($prorroga->cierre_anterior->toIso8601String())->toBe($cierreAnterior?->toIso8601String())
        ->and($prorroga->cierre_nuevo->toIso8601String())->toBe($actual?->postulacion_cierre_en?->toIso8601String())
        ->and($prorroga->reapertura)->toBeFalse()
        ->and($prorroga->motivo)->toBe('Se amplía el plazo por la caída del servicio eléctrico en la provincia.')
        ->and($prorroga->documento_id)->toBe($sustento->id)
        ->and($prorroga->comunicado_id)->toBe($comunicado->id);

    $auditorias = auditoriasDe('convocatoria.prorrogada');

    expect($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->tenant_id)->toBe($municipalidad->id)
        ->and(conClavesOrdenadas($auditorias[0]->detalle))->toBe(conClavesOrdenadas([
            'cierre_anterior' => $cierreAnterior?->toIso8601String(),
            'cierre_nuevo' => $actual?->postulacion_cierre_en?->toIso8601String(),
            'documento_id' => $sustento->id,
            'comunicado_id' => $comunicado->id,
            'prorroga_id' => $prorroga->id,
        ]));
});

test('el comunicado de prórroga aparece en el portal en la siguiente carga', function () {
    config(['municas.cache_convocatorias' => true]);
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);
    $detalle = route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]);
    propsDelPortal($detalle);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento))->assertSessionHasNoErrors();

    $comunicados = propsDelPortal($detalle)['convocatoria']['comunicados'];

    expect(array_column($comunicados, 'tipo'))->toBe(['prorroga'])
        ->and($comunicados[0]['documento']['id'])->toBe($sustento->id);
});

test('el cierre no se puede adelantar ni dejar igual', function (int $dias) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento, $dias))
        ->assertSessionHasErrors(['cierre_nuevo' => RegistrarProrroga::NO_ADELANTAR]);

    expect(convocatoriaFresca($convocatoria)?->postulacion_cierre_en?->toIso8601String())->toBe($convocatoria->postulacion_cierre_en?->toIso8601String())
        ->and(enContextoGlobal(fn (): int => Prorroga::query()->count()))->toBe(0)
        ->and(enContextoGlobal(fn (): int => Comunicado::query()->count()))->toBe(0);
})->with(['un día antes' => -1, 'el mismo cierre' => 0]);

test('la prórroga exige el motivo de hasta 1 000 caracteres', function (?string $motivo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento, cambios: ['motivo' => $motivo]))
        ->assertSessionHasErrors('motivo');

    expect(enContextoGlobal(fn (): int => Prorroga::query()->count()))->toBe(0);
})->with(['sin motivo' => null, 'vacío' => '   ', 'demasiado largo' => str_repeat('a', 1001)]);

test('la prórroga exige un sustento de prórroga verificado de la misma convocatoria', function (Closure $documento) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento, cambios: ['documento_id' => $documento($convocatoria, $municipalidad)]))
        ->assertSessionHasErrors('documento_id');

    expect(convocatoriaFresca($convocatoria)?->postulacion_cierre_en?->toIso8601String())->toBe($convocatoria->postulacion_cierre_en?->toIso8601String());
})->with([
    'sin documento' => [fn () => null],
    'pendiente' => [fn (Convocatoria $c) => enContextoGlobal(fn (): int => DocumentoConvocatoria::factory()->de($c)->create(['tipo' => TipoDocumento::SustentoProrroga])->id)],
    'de otro tipo' => [fn (Convocatoria $c) => enContextoGlobal(fn (): int => DocumentoConvocatoria::query()->where('convocatoria_id', $c->id)->where('tipo', TipoDocumento::Bases)->firstOrFail()->id)],
    'de otra convocatoria' => [fn (Convocatoria $c, Municipalidad $m) => sustentoDeProrroga(convocatoriaDelPortal($m, EstadoConvocatoria::Publicada))->id],
    'de otra municipalidad' => [fn () => sustentoDeProrroga(convocatoriaDelPortal(Municipalidad::factory()->create(), EstadoConvocatoria::Publicada))->id],
]);

test('las etapas posteriores deben conservar el orden, o no se guarda nada', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);
    $datos = datosDeProrroga($convocatoria, $sustento, 2, [
        'curricular_inicio_en' => app(CronogramaDeLima::class)->paraFormulario('curricular_inicio_en', $convocatoria->curricular_inicio_en),
    ]);

    prorrogar($municipalidad, $convocatoria, $datos)->assertSessionHasErrors('curricular_inicio_en');

    expect(convocatoriaFresca($convocatoria)?->postulacion_cierre_en?->toIso8601String())->toBe($convocatoria->postulacion_cierre_en?->toIso8601String())
        ->and(enContextoGlobal(fn (): int => Prorroga::query()->count()))->toBe(0);
});

test('una versión desfasada se rechaza', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento, cambios: ['version' => $convocatoria->version + 1]))
        ->assertSessionHasErrors(['version' => GuardaDeConvocatoria::CAMBIO_CONCURRENTE]);
});

test('antes del inicio de la postulación no hay prórroga: el cronograma se cambia con fe de erratas', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento))
        ->assertSessionHasErrors(['version' => RegistrarProrroga::POSTULACION_SIN_EMPEZAR]);
});

test('después del cierre, sin suspensión de por medio, no hay prórroga', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = cerradaParaReabrir($municipalidad, afectada: false);
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento, 3))
        ->assertSessionHasErrors(['version' => RegistrarProrroga::SIN_REAPERTURA]);

    expect(convocatoriaFresca($convocatoria)?->estado)->toBe(EstadoConvocatoria::Cerrada);
});

test('una convocatoria afectada por la suspensión se reabre con la prórroga si la evaluación curricular no empezó', function (EstadoConvocatoria $estadoGuardado) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = cerradaParaReabrir($municipalidad);
    enContextoGlobal(fn () => $convocatoria->forceFill(['estado' => $estadoGuardado])->save());
    $convocatoria = convocatoriaFresca($convocatoria);
    $sustento = sustentoDeProrroga($convocatoria);

    $datos = datosDeProrroga($convocatoria, $sustento, 3);

    prorrogar($municipalidad, $convocatoria, $datos)->assertSessionHasNoErrors();

    $actual = convocatoriaFresca($convocatoria);
    $prorroga = enContextoGlobal(fn (): Prorroga => Prorroga::query()->where('convocatoria_id', $convocatoria->id)->sole());

    // El formulario trabaja al minuto: el cierre nuevo es el que se escribió, no el vigente con segundos.
    expect($actual?->estado)->toBe(EstadoConvocatoria::EnPostulacion)
        ->and($actual?->postulacion_cierre_en?->toIso8601String())->toBe(app(CronogramaDeLima::class)->aUtc('postulacion_cierre_en', $datos['cierre_nuevo'])?->toIso8601String())
        ->and($prorroga->reapertura)->toBeTrue()
        ->and(auditoriasDe('convocatoria.reabierta'))->toHaveCount(1)
        ->and(auditoriasDe('convocatoria.prorrogada'))->toBe([])
        ->and(enContextoGlobal(fn (): TipoComunicado => Comunicado::query()->where('convocatoria_id', $convocatoria->id)->sole()->tipo))->toBe(TipoComunicado::Prorroga);
})->with([
    'guardada como cerrada' => EstadoConvocatoria::Cerrada,
    'guardada aún en postulación' => EstadoConvocatoria::EnPostulacion,
]);

test('no se reabre si la evaluación curricular ya empezó', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = cerradaParaReabrir($municipalidad, curricular: horaDeLaBd()->subHour());
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento, 3))
        ->assertSessionHasErrors(['version' => RegistrarProrroga::CURRICULAR_INICIADA]);

    expect(convocatoriaFresca($convocatoria)?->estado)->toBe(EstadoConvocatoria::Cerrada);
});

test('el cierre nuevo de una reapertura debe ser posterior a la hora actual', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cerrada, plazosDePostulacion($ahora->subDays(6), $ahora->subDays(3), $ahora->addDay()));
    enContextoGlobal(fn () => $convocatoria->forceFill(['afectada_por_suspension' => true])->save());
    $convocatoria = convocatoriaFresca($convocatoria);
    $sustento = sustentoDeProrroga($convocatoria);

    prorrogar($municipalidad, $convocatoria, datosDeProrroga($convocatoria, $sustento, 1))
        ->assertSessionHasErrors(['cierre_nuevo' => RegistrarProrroga::CIERRE_PASADO]);
});

test('la ruta de prórroga responde 403 a un evaluador y 404 a otra municipalidad', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionCompleta($municipalidad);
    $sustento = sustentoDeProrroga($convocatoria);
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $otra = Municipalidad::factory()->create();

    $this->actingAs($evaluador)
        ->post(route('rrhh.prorrogas.store', [$municipalidad, $convocatoria]), datosDeProrroga($convocatoria, $sustento))
        ->assertForbidden();

    app(MunicipalidadActual::class)->limpiar();

    $this->actingAs(rrhhDeConvocatorias($otra))
        ->post(route('rrhh.prorrogas.store', [$otra, $convocatoria]), datosDeProrroga($convocatoria, $sustento))
        ->assertNotFound();
});

test('el panel indica si se puede prorrogar o reabrir, y el cierre vigente', function (Closure $crear, bool $disponible, bool $reapertura) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = $crear($municipalidad);

    $props = propsDeInertia($this->actingAs(rrhhDeConvocatorias($municipalidad))->get(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria])));

    expect($props['prorroga'])->toBe(['disponible' => $disponible, 'reapertura' => $reapertura])
        ->and($props['convocatoria']['postulacion_cierre_en'])->toBe($convocatoria->postulacion_cierre_en?->toIso8601String());
})->with([
    'en postulación' => [fn (Municipalidad $m) => enPostulacionCompleta($m), true, false],
    'publicada antes del inicio' => [fn (Municipalidad $m) => publicadaCompleta($m), false, false],
    'cerrada tras una suspensión' => [fn (Municipalidad $m) => cerradaParaReabrir($m), false, true],
    'cerrada sin suspensión' => [fn (Municipalidad $m) => cerradaParaReabrir($m, afectada: false), false, false],
    'cerrada con la evaluación ya empezada' => [fn (Municipalidad $m) => cerradaParaReabrir($m, curricular: horaDeLaBd()->subHour()), false, false],
]);

/**
 * Por cada acción de app/Actions/Convocatorias, el intento más cercano a adelantar el cierre de
 * una convocatoria en postulación. Una acción nueva sin entrada hace fallar la prueba de
 * cobertura.
 *
 * @return array<class-string, Closure(Convocatoria, Municipalidad): mixed>
 */
function intentosDeAdelantarElCierre(): array
{
    $unDiaAntes = fn (Convocatoria $c): array => ['postulacion_cierre_en' => $c->postulacion_cierre_en?->subDay()];

    return [
        CambiarEtapasPosteriores::class => fn (Convocatoria $c) => app(CambiarEtapasPosteriores::class)
            ->ejecutar($c, ['curricular_inicio_en' => $c->postulacion_cierre_en?->subDay()], 'Se adelanta la evaluación.', $c->version),
        ConfirmarSubidaDeDocumento::class => fn (Convocatoria $c) => app(ConfirmarSubidaDeDocumento::class)
            ->ejecutar($c, DocumentoConvocatoria::factory()->de($c)->create(['tipo' => TipoDocumento::FormatoDeclaracion]), null, 'Fe de erratas.'),
        CopiarConvocatoria::class => fn (Convocatoria $c) => app(CopiarConvocatoria::class)->ejecutar($c, 'CAS COPIA'),
        CrearConvocatoria::class => fn () => app(CrearConvocatoria::class)->ejecutar(['codigo' => 'CAS NUEVA', 'objeto' => 'Otra convocatoria.']),
        EditarConvocatoria::class => fn (Convocatoria $c) => app(EditarConvocatoria::class)
            ->ejecutar($c, ['codigo' => $c->codigo, 'objeto' => 'Otro objeto.'], $c->version, 'Fe de erratas.'),
        EliminarBorrador::class => fn (Convocatoria $c) => app(EliminarBorrador::class)->ejecutar($c),
        GuardarComite::class => fn (Convocatoria $c) => app(GuardarComite::class)->ejecutar($c, [], 'RGM 001-2026', '2026-11-01', $c->version),
        GuardarCronograma::class => fn (Convocatoria $c) => app(GuardarCronograma::class)->ejecutar($c, $unDiaAntes($c), $c->version, 'Se adelanta el cierre.'),
        GuardarEvaluacion::class => fn (Convocatoria $c) => app(GuardarEvaluacion::class)->ejecutar($c, [
            'curricular' => ['peso_porcentaje' => 50, 'puntaje_maximo' => '100.00', 'puntaje_minimo' => '60.00'],
            'entrevista' => ['peso_porcentaje' => 50, 'puntaje_maximo' => '100.00', 'puntaje_minimo' => '60.00'],
        ], [], $c->version, 'Fe de erratas.'),
        GuardarPuesto::class => fn (Convocatoria $c) => app(GuardarPuesto::class)->ejecutar($c, null, [
            'cargo' => 'Chofer',
            'unidad_organica' => 'Logística',
            'plazas' => 1,
            'remuneracion_centimos' => 180000,
            'lugar_prestacion' => 'Sede central',
            'duracion_contrato' => 'Tres meses',
        ], [['id' => null, 'grupo' => GrupoRequisito::Formacion, 'descripcion' => 'Secundaria completa.']], $c->version, 'Fe de erratas.'),
        IniciarSubidaDeDocumento::class => fn (Convocatoria $c) => app(IniciarSubidaDeDocumento::class)
            ->ejecutar($c, TipoDocumento::Bases, 'Bases nuevas', 1000, auth()->user() ?? throw new RuntimeException('Sin sesión.')),
        OrdenarPuestos::class => fn (Convocatoria $c) => app(OrdenarPuestos::class)->ejecutar($c, $c->puestos()->pluck('id')->all(), $c->version, 'Fe de erratas.'),
        CancelarConvocatoria::class => fn (Convocatoria $c) => app(CancelarConvocatoria::class)
            ->ejecutar($c, 'Se cancela.', documentoVerificado($c, TipoDocumento::SustentoCancelacion), $c->version),
        PublicarComunicado::class => fn (Convocatoria $c) => app(PublicarComunicado::class)
            ->ejecutar($c, TipoComunicado::Comunicado, 'Comunicado', 'Texto del comunicado.'),
        PublicarConvocatoria::class => fn (Convocatoria $c) => app(PublicarConvocatoria::class)->ejecutar($c, $c->version),
        QuitarDocumento::class => fn (Convocatoria $c) => app(QuitarDocumento::class)
            ->ejecutar($c, DocumentoConvocatoria::query()->where('convocatoria_id', $c->id)->where('tipo', TipoDocumento::Bases)->firstOrFail()),
        QuitarPuesto::class => fn (Convocatoria $c) => app(QuitarPuesto::class)->ejecutar($c, $c->puestos()->firstOrFail(), $c->version, 'Fe de erratas.'),
        ReemplazarMiembroComite::class => function (Convocatoria $c, Municipalidad $m) {
            $nuevo = User::factory()->evaluador($m)->create();

            return app(ReemplazarMiembroComite::class)->ejecutar($c, CargoComite::Vocal, $nuevo->id, 'RGM 002-2026', '2026-11-20', $c->version);
        },
        RegistrarProrroga::class => fn (Convocatoria $c) => app(RegistrarProrroga::class)->ejecutar(
            $c,
            $c->postulacion_cierre_en?->subDay() ?? throw new RuntimeException('Sin cierre.'),
            'Se adelanta el cierre.',
            sustentoDeProrroga($c),
            [],
            $c->version,
        ),
    ];
}

test('cada acción de app/Actions/Convocatorias tiene su intento de adelantar el cierre', function () {
    $acciones = collect(File::files(app_path('Actions/Convocatorias')))
        ->map(fn (SplFileInfo $archivo): string => 'App\\Actions\\Convocatorias\\'.$archivo->getBasename('.php'))
        ->reject(fn (string $clase): bool => $clase === GuardaDeConvocatoria::class)
        ->sort()
        ->values()
        ->all();

    expect(array_keys(intentosDeAdelantarElCierre()))->toEqualCanonicalizing($acciones);
});

test('ninguna acción adelanta el cierre ni cambia el inicio de una convocatoria en postulación', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = rrhhDeConvocatorias($municipalidad);

    foreach (intentosDeAdelantarElCierre() as $accion => $intento) {
        $convocatoria = enPostulacionCompleta($municipalidad);

        $this->actingAs($rrhh);
        app(MunicipalidadActual::class)->establecer($municipalidad);

        try {
            $intento($convocatoria->refresh(), $municipalidad);
        } catch (Throwable) {
            // Rechazar es una de las respuestas válidas; lo que importa es el cronograma.
        } finally {
            app(MunicipalidadActual::class)->limpiar();
        }

        $actual = convocatoriaFresca($convocatoria);

        expect($actual?->postulacion_cierre_en?->toIso8601String())->toBe($convocatoria->postulacion_cierre_en?->toIso8601String(), "{$accion} cambió el cierre")
            ->and($actual?->postulacion_inicio_en?->toIso8601String())->toBe($convocatoria->postulacion_inicio_en?->toIso8601String(), "{$accion} cambió el inicio");
    }
});
