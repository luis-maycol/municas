<?php

use App\Services\HuellaDeExpediente;

// Rojo esperado hasta T384: HuellaDeExpediente::canonica() y calcular() (R-86).

/**
 * Contenido de una versión con la forma de data-model.md, reducido a lo que cambia en las pruebas.
 *
 * @return array<string, mixed>
 */
function contenidoDeVersion(): array
{
    return [
        'esquema' => 1,
        'postulacion' => ['codigo' => '7K3PQ9XD2M'],
        'municipalidad' => ['razon_social' => 'Municipalidad Distrital de Socos'],
        'convocatoria' => ['id' => 41, 'codigo' => 'CAS N.° 004-2026-MDS/CS'],
        'puesto' => ['id' => 88, 'cargo' => 'Asistente administrativo'],
        'identidad' => ['dni' => '45678912', 'nombres' => 'Ana Quispe Huamán', 'fecha_nacimiento' => '1994-03-02'],
        'requisitos' => [
            [
                'id' => 301,
                'grupo' => 'formacion',
                'texto' => 'Bachiller en Administración',
                'declaracion' => 'Soy bachiller desde 2018.',
                'formaciones' => [['nivel' => 'bachiller', 'institucion' => 'UNSCH', 'carrera' => 'Administración', 'obtenida_en' => '2018-12-20']],
                'experiencias' => [],
                'sustentos' => [['id' => 9001, 'nombre' => 'titulo.pdf', 'tamano' => 734003, 'sha256' => str_repeat('a', 64)]],
            ],
        ],
        'bonificaciones' => [],
        'aceptaciones' => [
            ['tipo' => 'declaracion_ley', 'clave' => 'dj_nepotismo', 'version' => '2026-12', 'sha256' => str_repeat('b', 64)],
        ],
    ];
}

/**
 * El mismo arreglo con las claves de los mapas en orden inverso, en todos los niveles; las
 * listas conservan su orden.
 *
 * @param  array<mixed>  $valor
 * @return array<mixed>
 */
function conClavesInvertidas(array $valor): array
{
    $resultado = array_map(fn (mixed $elemento): mixed => is_array($elemento) ? conClavesInvertidas($elemento) : $elemento, $valor);

    return array_is_list($resultado) ? $resultado : array_reverse($resultado, true);
}

test('el mismo contenido con las claves en otro orden da la misma huella', function () {
    $huella = new HuellaDeExpediente;
    $contenido = contenidoDeVersion();
    $invertido = conClavesInvertidas($contenido);

    expect(array_key_first($invertido))->toBe('aceptaciones')
        ->and($huella->canonica($invertido))->toBe($huella->canonica($contenido))
        ->and($huella->calcular($invertido))->toBe($huella->calcular($contenido))
        ->and($huella->calcular($contenido))->toMatch('/^[0-9a-f]{64}$/');
});

test('cambiar lo que el comité evaluará cambia la huella', function (Closure $cambiar) {
    $huella = new HuellaDeExpediente;
    $contenido = contenidoDeVersion();

    expect($huella->calcular($cambiar($contenido)))->not->toBe($huella->calcular($contenido));
})->with([
    'una declaración' => [function (array $contenido): array {
        $contenido['requisitos'][0]['declaracion'] = 'Soy bachiller desde 2019.';

        return $contenido;
    }],
    'el SHA-256 de un sustento' => [function (array $contenido): array {
        $contenido['requisitos'][0]['sustentos'][0]['sha256'] = str_repeat('c', 64);

        return $contenido;
    }],
    'la identidad' => [function (array $contenido): array {
        $contenido['identidad']['dni'] = '45678913';

        return $contenido;
    }],
    'una aceptación' => [function (array $contenido): array {
        $contenido['aceptaciones'][0]['version'] = '2027-01';

        return $contenido;
    }],
]);

test('la canónica no escapa Unicode ni barras', function () {
    expect((new HuellaDeExpediente)->canonica(['cargo' => 'Técnico/Asistente', 'municipalidad' => 'Ñuñoa']))
        ->toBe('{"cargo":"Técnico/Asistente","municipalidad":"Ñuñoa"}');
});

test('un decimal en el contenido lanza una excepción', function () {
    $contenido = contenidoDeVersion();
    $contenido['requisitos'][0]['sustentos'][0]['tamano'] = 734.5;

    expect(fn () => (new HuellaDeExpediente)->calcular($contenido))->toThrow(InvalidArgumentException::class);
});

test('un contenido fijo da la huella conocida', function () {
    $contenido = [
        'puesto' => ['id' => 88, 'cargo' => 'Asistente/Técnico'],
        'requisitos' => [['sustentos' => [], 'id' => 301]],
        'postulacion' => ['codigo' => '7K3PQ9XD2M'],
        'esquema' => 1,
        'municipalidad' => ['razon_social' => 'Municipalidad Distrital de Ñuñoa'],
    ];
    $huella = new HuellaDeExpediente;

    expect($huella->canonica($contenido))->toBe('{"esquema":1,"municipalidad":{"razon_social":"Municipalidad Distrital de Ñuñoa"},"postulacion":{"codigo":"7K3PQ9XD2M"},"puesto":{"cargo":"Asistente/Técnico","id":88},"requisitos":[{"id":301,"sustentos":[]}]}')
        ->and($huella->calcular($contenido))->toBe('3e7f2534f5204e3913214e35990b37f8ff82e48301861b7298162576dc6b8fc1');
});
