<?php

// R-94 (T440): en el servidor, cada cola tiene sus propios procesos de Supervisor. Una cola sin
// procesos dejaría sustentos sin verificar y constancias sin generar sin ningún error visible.

/**
 * Programas de deploy/servidor/supervisor-municas.conf.
 *
 * @return array<string, array<string, string>>
 */
function programasDeSupervisor(): array
{
    return (array) parse_ini_file(base_path('deploy/servidor/supervisor-municas.conf'), true, INI_SCANNER_RAW);
}

test('cada cola tiene su programa con dos procesos, su registro y las mismas reglas de reinicio', function (string $programa, string $clave) {
    $programas = programasDeSupervisor();
    $actual = $programas['program:municas-cola'];
    $nuevo = $programas["program:{$programa}"] ?? [];
    $cola = (string) config("municas.{$clave}");

    expect($nuevo['command'] ?? null)->toBe(str_replace('queue:work redis', "queue:work redis --queue={$cola}", $actual['command']))
        ->and($nuevo['numprocs'] ?? null)->toBe('2')
        ->and($nuevo['stdout_logfile'] ?? null)->toBe("/var/log/supervisor/{$programa}.log")
        ->and(array_diff_key($nuevo, array_flip(['command', 'stdout_logfile'])))
        ->toBe(array_diff_key($actual, array_flip(['command', 'stdout_logfile'])));
})->with([
    'verificación' => ['municas-verificacion', 'cola_verificacion'],
    'constancias' => ['municas-constancias', 'cola_constancias'],
]);

test('el programa de siempre sigue atendiendo solo la cola por defecto', function () {
    expect(programasDeSupervisor()['program:municas-cola']['command'])->not->toContain('--queue');
});
