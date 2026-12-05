<?php

// R-95 (T441): el respaldo diario copia también el bucket de expedientes, cifrado y sin borrar
// nunca en el destino. El script no corre en las pruebas: se comprueba lo que dice.

function scriptDeRespaldo(): string
{
    return (string) file_get_contents(base_path('deploy/servidor/respaldar.sh'));
}

test('copia el bucket de archivos al remoto cifrado con rclone copy, sin sync ni borrados', function () {
    expect(scriptDeRespaldo())
        ->toContain('REMOTO_ARCHIVOS="${MUNICAS_RESPALDO_ARCHIVOS_REMOTO:-archivos-cifrados:}"')
        ->toContain('rclone copy --immutable r2-archivos:municas-archivos "${REMOTO_ARCHIVOS}"')
        ->not->toMatch('/rclone (sync|move|delete|purge)\b/');
});

test('la copia del bucket va después de subir los volcados: si falla, la base ya está a salvo', function () {
    $script = scriptDeRespaldo();

    expect(strpos($script, 'paso_actual="archivos del bucket"'))
        ->toBeGreaterThan((int) strpos($script, 'paso_actual="subida a R2 (semanal)"'));
});

test('cada token usa su remoto: el de lectura solo para el bucket y el de escritura solo para los respaldos', function () {
    expect(scriptDeRespaldo())
        ->toContain('REMOTO="${MUNICAS_RESPALDO_REMOTO:-r2:municas-respaldos}"')
        ->not->toMatch('/\br2:municas-archivos\b/')
        ->not->toMatch('/\br2-archivos:municas-respaldos\b/');
});
