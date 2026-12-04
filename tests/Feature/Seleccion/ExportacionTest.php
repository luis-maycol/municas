<?php

use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T432: ExportadorDePostulaciones y Seleccion\ExportacionController (FR-032,
// FR-035, R-90).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->rrhh = rrhhDeConvocatorias($this->municipalidad);
    $this->convocatoria = convocatoriaAbierta($this->municipalidad, cargos: ['Asistente administrativo', 'Chofer']);
});

/**
 * Postulación enviada (factory) al puesto, con esos datos de identidad en su versión.
 */
function exportable(Puesto $puesto, string $nombres, string $dni): Postulacion
{
    $postulante = crearPostulante(datos: ['nombres' => $nombres, 'dni' => $dni]);

    return enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de($puesto)->enviada()->create(['postulante_id' => $postulante->id])->refresh());
}

function vencerPlazo(Convocatoria $convocatoria): void
{
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));
}

/**
 * @param  array<string, mixed>  $filtros
 */
function exportar(User $usuario, Municipalidad $municipalidad, Convocatoria $convocatoria, array $filtros = []): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->get(route('seleccion.postulaciones.exportar', [$municipalidad->slug, $convocatoria->id, ...$filtros]));
}

/**
 * Filas del CSV ya sin el BOM, leídas como las leería una hoja de cálculo.
 *
 * @return list<list<string|null>>
 */
function filasDelCsv(string $csv): array
{
    $flujo = fopen('php://memory', 'r+');
    fwrite($flujo, substr($csv, 3));
    rewind($flujo);
    $filas = [];

    while (($fila = fgetcsv($flujo, separator: ';', escape: '')) !== false) {
        $filas[] = $fila;
    }

    fclose($flujo);

    return $filas;
}

test('descarga un CSV UTF-8 con BOM, la cabecera y una fila por postulación enviada en hora de Lima', function () {
    $maria = exportable(puestoDe($this->convocatoria), 'María Quispe Huamán', '45678912');
    $juan = exportable(puestoDe($this->convocatoria, 1), 'Juan Ñahui; "Pepe", hijo', '70000001');
    enContextoGlobal(fn () => Postulacion::factory()->de(puestoDe($this->convocatoria))->retirada()->create(['postulante_id' => crearPostulante()->id]));
    enContextoGlobal(fn () => Postulacion::factory()->de(puestoDe($this->convocatoria))->borrador()->create(['postulante_id' => crearPostulante()->id]));
    vencerPlazo($this->convocatoria);

    $respuesta = exportar($this->rrhh, $this->municipalidad, $this->convocatoria)->assertOk();
    $csv = $respuesta->streamedContent();
    $filas = filasDelCsv($csv);
    $envio = versionesDe($maria)[0]->enviada_en->setTimezone('America/Lima')->format('d/m/Y H:i:s');

    expect((string) $respuesta->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and((string) $respuesta->headers->get('Content-Disposition'))->toStartWith('attachment; filename=')->toContain('postulaciones-')->toContain('.csv')
        ->and((string) $respuesta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($filas[0])->toBe(['Código', 'Puesto', 'DNI', 'Nombres', 'Fecha y hora del último envío (Lima)', 'Versión', 'Bonificaciones', 'Sustentos'])
        ->and($filas)->toHaveCount(3)
        ->and($filas[1])->toBe([$maria->codigoVisible(), 'Asistente administrativo', '45678912', 'María Quispe Huamán', $envio, '1', 'Ninguna', 'Sin sustentos'])
        ->and($filas[2][0])->toBe($juan->codigoVisible())
        ->and($filas[2][3])->toBe('Juan Ñahui; "Pepe", hijo')
        // Excel en español separa las columnas con punto y coma (T451).
        ->and(explode("\r\n", substr($csv, 3))[0])->toStartWith('Código;Puesto;DNI;Nombres;');
});

test('filtra por puesto, y un puesto de otra convocatoria da 404', function () {
    exportable(puestoDe($this->convocatoria), 'María Quispe', '45678912');
    $chofer = exportable(puestoDe($this->convocatoria, 1), 'Juan Rojas', '70000001');
    vencerPlazo($this->convocatoria);

    $filas = filasDelCsv(exportar($this->rrhh, $this->municipalidad, $this->convocatoria, ['puesto' => puestoDe($this->convocatoria, 1)->id])->assertOk()->streamedContent());

    expect($filas)->toHaveCount(2)
        ->and($filas[1][0])->toBe($chofer->codigoVisible());

    exportar($this->rrhh, $this->municipalidad, $this->convocatoria, ['puesto' => puestoDe(convocatoriaAbierta($this->municipalidad))->id])->assertNotFound();
});

test('una celda que empieza como fórmula va precedida de un apóstrofo', function (string $peligroso) {
    exportable(puestoDe($this->convocatoria), $peligroso.'SUM(A1:A9)', '45678912');
    vencerPlazo($this->convocatoria);

    $filas = filasDelCsv(exportar($this->rrhh, $this->municipalidad, $this->convocatoria)->assertOk()->streamedContent());

    expect($filas[1][3])->toBe("'".$peligroso.'SUM(A1:A9)');
})->with(['igual' => '=', 'más' => '+', 'menos' => '-', 'arroba' => '@', 'tabulador' => "\t", 'retorno de carro' => "\r"]);

test('antes del cierre responde 403 y no audita', function () {
    exportable(puestoDe($this->convocatoria), 'María Quispe', '45678912');

    exportar($this->rrhh, $this->municipalidad, $this->convocatoria)->assertForbidden();

    expect(auditoriasDe('postulaciones.exportadas'))->toBe([]);
});

test('el comité vigente exporta; un evaluador ajeno recibe 403 y otra municipalidad 404', function () {
    $miembro = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad)->conDobleFactor());
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad)->conDobleFactor());
    enContextoGlobal(fn () => ComiteMiembro::factory()->de($this->convocatoria)->create(['user_id' => $miembro->id]));
    vencerPlazo($this->convocatoria);
    $otra = Municipalidad::factory()->create();
    $rrhhAjeno = rrhhDeConvocatorias($otra);

    exportar($miembro, $this->municipalidad, $this->convocatoria)->assertOk();
    exportar($ajeno, $this->municipalidad, $this->convocatoria)->assertForbidden();
    exportar($rrhhAjeno, $this->municipalidad, $this->convocatoria)->assertNotFound();
    exportar($rrhhAjeno, $otra, $this->convocatoria)->assertNotFound();
});

test('audita la exportación sin datos personales', function () {
    exportable(puestoDe($this->convocatoria), 'María Quispe', '45678912');
    vencerPlazo($this->convocatoria);

    exportar($this->rrhh, $this->municipalidad, $this->convocatoria)->assertOk()->streamedContent();

    $auditorias = auditoriasDe('postulaciones.exportadas');

    expect($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->tenant_id)->toBe($this->municipalidad->id)
        ->and($auditorias[0]->actor_id)->toBe($this->rrhh->id)
        ->and($auditorias[0]->sujeto_id)->toBe($this->convocatoria->id)
        ->and(conClavesOrdenadas($auditorias[0]->detalle))->toBe(conClavesOrdenadas(['convocatoria' => convocatoriaFresca($this->convocatoria)->codigo, 'puesto_id' => null]))
        ->and(json_encode($auditorias[0]->detalle))->not->toContain('45678912')->not->toContain('Quispe');
});
