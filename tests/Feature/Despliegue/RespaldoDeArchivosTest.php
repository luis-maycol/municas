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
        ->toContain('rclone copy --immutable r2:municas-archivos "${REMOTO_ARCHIVOS}"')
        ->not->toMatch('/rclone (sync|move|delete|purge)\b/');
});

test('la copia del bucket va después de subir los volcados: si falla, la base ya está a salvo', function () {
    $script = scriptDeRespaldo();

    expect(strpos($script, 'paso_actual="archivos del bucket"'))
        ->toBeGreaterThan((int) strpos($script, 'paso_actual="subida a R2 (semanal)"'));
});
