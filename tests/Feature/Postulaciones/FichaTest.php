<?php

use App\Enums\GrupoRequisito;
use App\Models\Convocatoria;
use App\Models\ExperienciaLaboral;
use App\Models\FormacionAcademica;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Services\HuellaDeExpediente;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T410: GuardarBorrador::respuesta() y la ruta postulacion.requisitos.update
// (T409), y la completitud y el contenido con los requisitos (T410) (FR-011 a FR-013).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Guarda la respuesta del postulante a un requisito.
 *
 * @param  array<string, mixed>  $datos
 */
function guardarRespuesta(Postulante $postulante, Convocatoria $convocatoria, int $requisitoId, array $datos): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->patch(rutaDePostulacion('requisitos.update', $convocatoria, ['requisito' => $requisitoId]), [
        'declaracion' => 'Cumplo el requisito.',
        'formaciones' => [],
        'experiencias' => [],
        ...$datos,
    ]);
}

/**
 * Borrador vacío del postulante en el primer puesto de una convocatoria abierta.
 *
 * @return array{0: Convocatoria, 1: Postulante, 2: Postulacion, 3: Requisito}
 */
function borradorVacio(): array
{
    $convocatoria = convocatoriaAbierta(Municipalidad::factory()->create());
    $puesto = puestoDe($convocatoria);
    $postulante = crearPostulante();
    $postulacion = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de($puesto)->create(['postulante_id' => $postulante->id])->refresh());
    $requisito = enContextoGlobal(fn (): Requisito => $puesto->requisitos()->firstOrFail());

    return [$convocatoria, $postulante, $postulacion, $requisito];
}

test('guardar la respuesta acepta una declaración de 1 000 caracteres, sube la revisión y rechaza una de 1 001', function () {
    [$convocatoria, $postulante, $postulacion, $requisito] = borradorVacio();
    $formacion = FormacionAcademica::factory()->for($postulante)->create();
    $experiencia = ExperienciaLaboral::factory()->for($postulante)->create();

    guardarRespuesta($postulante, $convocatoria, $requisito->id, [
        'declaracion' => str_repeat('a', 1000),
        'formaciones' => [$formacion->id],
        'experiencias' => [$experiencia->id],
        'revision' => 0,
    ])->assertSessionHasNoErrors()->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'expediente']));

    $guardada = postulacionDe($postulante, $convocatoria);

    expect($guardada->revision)->toBe(1)
        ->and($guardada->borrador['respuestas'][(string) $requisito->id])->toBe([
            'declaracion' => str_repeat('a', 1000),
            'formaciones' => [$formacion->id],
            'experiencias' => [$experiencia->id],
        ]);

    guardarRespuesta($postulante, $convocatoria, $requisito->id, ['declaracion' => str_repeat('a', 1001), 'revision' => 1])
        ->assertSessionHasErrors('declaracion');

    expect(postulacionDe($postulante, $convocatoria)->revision)->toBe(1);
});

test('las formaciones y experiencias deben ser del postulante', function (string $campo, Closure $ajena) {
    [$convocatoria, $postulante, , $requisito] = borradorVacio();

    guardarRespuesta($postulante, $convocatoria, $requisito->id, [$campo => [$ajena()->id], 'revision' => 0])
        ->assertSessionHasErrors("{$campo}.0");

    expect(postulacionDe($postulante, $convocatoria)->revision)->toBe(0);
})->with([
    'formación ajena' => ['formaciones', fn () => FormacionAcademica::factory()->for(crearPostulante())->create()],
    'experiencia ajena' => ['experiencias', fn () => ExperienciaLaboral::factory()->for(crearPostulante())->create()],
]);

test('un requisito de otro puesto responde 404', function () {
    [$convocatoria, $postulante] = borradorVacio();
    $otroPuesto = enContextoGlobal(fn (): Puesto => Puesto::factory()->de($convocatoria)->create(['orden' => 5]));
    $ajeno = agregarRequisito($otroPuesto, GrupoRequisito::Cursos, 'Curso de ofimática.');

    guardarRespuesta($postulante, $convocatoria, $ajeno->id, ['revision' => 0])->assertNotFound();
});

test('una revisión distinta de la guardada responde 422 en revisión', function () {
    [$convocatoria, $postulante, , $requisito] = borradorVacio();

    guardarRespuesta($postulante, $convocatoria, $requisito->id, ['revision' => 7])->assertSessionHasErrors('revision');
});

test('después del cierre guardar responde 422 en plazo', function () {
    [$convocatoria, $postulante, , $requisito] = borradorVacio();
    $cierre = horaDeLaBd()->subMicrosecond();
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => $cierre]));

    guardarRespuesta($postulante, $convocatoria, $requisito->id, ['revision' => 0])
        ->assertSessionHasErrors(['plazo' => mensajeDeCierre(convocatoriaFresca($convocatoria)->postulacion_cierre_en)]);

    expect(postulacionDe($postulante, $convocatoria)->revision)->toBe(0);
});

/**
 * Convocatoria con un puesto de tres requisitos (formación, experiencia general y conocimientos)
 * y el borrador completo del postulante.
 *
 * @return array{0: Convocatoria, 1: Postulante, 2: Postulacion, 3: array<string, Requisito>}
 */
function borradorConTresRequisitos(): array
{
    $convocatoria = convocatoriaAbierta(Municipalidad::factory()->create());
    $puesto = puestoDe($convocatoria);
    $requisitos = [
        'formacion' => enContextoGlobal(fn (): Requisito => $puesto->requisitos()->firstOrFail()),
        'experiencia' => agregarRequisito($puesto, GrupoRequisito::ExperienciaGeneral, 'Dos años en el sector público.'),
        'conocimientos' => agregarRequisito($puesto, GrupoRequisito::Conocimientos, 'Ofimática a nivel intermedio.'),
    ];
    $postulante = crearPostulante();

    return [$convocatoria, $postulante, borradorCompletoDe($postulante, $puesto), $requisitos];
}

test('el envío exige declaración en todos los requisitos y un sustento válido salvo en conocimientos', function (Closure $cambiar, ?string $mensaje) {
    [$convocatoria, $postulante, $postulacion, $requisitos] = borradorConTresRequisitos();

    enContextoGlobal(fn () => $cambiar($postulacion, $requisitos));

    $respuesta = enviarPostulacion($postulante, $convocatoria, $postulacion->revision);

    if ($mensaje === null) {
        $respuesta->assertSessionHasNoErrors();
        expect(versionesDe($postulacion))->toHaveCount(1);

        return;
    }

    $respuesta->assertSessionHasErrors(['completitud' => $mensaje]);
    expect(versionesDe($postulacion))->toBe([]);
})->with([
    'completo y sin sustento en conocimientos' => [fn () => null, null],
    'sin declaración en conocimientos' => [
        function (Postulacion $postulacion, array $requisitos): void {
            $borrador = $postulacion->borrador;
            $borrador['respuestas'][(string) $requisitos['conocimientos']->id]['declaracion'] = '  ';
            Postulacion::query()->whereKey($postulacion->id)->update(['borrador' => json_encode($borrador)]);
        },
        'Escribe tu declaración para «Ofimática a nivel intermedio.».',
    ],
    'sin sustento en experiencia' => [
        fn (Postulacion $postulacion, array $requisitos) => Sustento::query()->where('requisito_id', $requisitos['experiencia']->id)->update(['desvinculado_en' => horaDeLaBd()]),
        'Adjunta al menos un sustento en PDF para «Dos años en el sector público.».',
    ],
    'con el único sustento de formación todavía subiendo' => [
        fn (Postulacion $postulacion, array $requisitos) => Sustento::query()->where('requisito_id', $requisitos['formacion']->id)->update([
            'estado' => 'pendiente', 'sha256' => null, 'tamano_bytes' => null, 'verificado_en' => null, 'nombre' => 'titulo.pdf',
        ]),
        'Espera a que termine de subir «titulo.pdf».',
    ],
]);

test('el contenido enviado copia las entradas del perfil, y editarlas o borrarlas después no cambia la versión', function () {
    [$convocatoria, $postulante, $postulacion, $requisitos] = borradorConTresRequisitos();
    $formacion = FormacionAcademica::factory()->for($postulante)->create(['institucion' => 'UNSCH', 'carrera' => 'Administración', 'fecha_obtencion' => '2018-12-20']);
    $experiencia = ExperienciaLaboral::factory()->for($postulante)->create(['entidad' => 'Municipalidad de Huanta', 'cargo' => 'Asistente']);

    guardarRespuesta($postulante, $convocatoria, $requisitos['formacion']->id, [
        'declaracion' => 'Soy bachiller.',
        'formaciones' => [$formacion->id],
        'experiencias' => [$experiencia->id],
        'revision' => $postulacion->revision,
    ])->assertSessionHasNoErrors();

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision + 1)->assertSessionHasNoErrors();
    $version = versionesDe($postulacion)[0];
    $ficha = collect($version->contenido['requisitos'])->firstWhere('id', $requisitos['formacion']->id);

    $formacion->update(['institucion' => 'Otra universidad']);
    $experiencia->delete();
    $releida = versionesDe($postulacion)[0];

    expect(array_column($version->contenido['requisitos'], 'id'))->toBe(array_values(array_map(fn (Requisito $requisito): int => $requisito->id, $requisitos)))
        ->and($ficha['declaracion'])->toBe('Soy bachiller.')
        ->and($ficha['texto'])->toBe($requisitos['formacion']->descripcion)
        ->and($ficha['grupo'])->toBe('formacion')
        ->and($ficha['formaciones'][0])->toMatchArray(['institucion' => 'UNSCH', 'carrera' => 'Administración', 'obtenida_en' => '2018-12-20'])
        ->and($ficha['experiencias'][0])->toMatchArray(['entidad' => 'Municipalidad de Huanta', 'cargo' => 'Asistente'])
        ->and($ficha['sustentos'])->toHaveCount(1)
        ->and($releida->contenido)->toEqual($version->contenido)
        ->and(app(HuellaDeExpediente::class)->calcular($releida->contenido))->toBe($releida->huella_expediente);
});
