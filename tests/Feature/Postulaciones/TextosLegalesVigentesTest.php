<?php

use App\Enums\ClaveTextoLegal;
use App\Models\Municipalidad;
use App\Models\TextoLegal;
use App\Services\TextoLegalRellenado;
use App\Services\TextosLegalesVigentes;

// T388 (FR-019, FR-020, FR-022, R-89): la vigencia se decide con la hora de la BD.

/**
 * Otra versión de un texto, con `vigente_desde` desplazado respecto de la hora de la BD.
 */
function otraVersionDeTexto(ClaveTextoLegal $clave, string $version, int $segundosDesdeAhora): TextoLegal
{
    $contenido = "Texto {$version} de {$clave->value} para {municipalidad}.";

    return TextoLegal::query()->create([
        'clave' => $clave,
        'version' => $version,
        'titulo' => "Título {$version}",
        'contenido' => $contenido,
        'sha256' => hash('sha256', $contenido),
        'vigente_desde' => horaDeLaBd()->addSeconds($segundosDesdeAhora),
    ]);
}

test('devuelve un texto por clave, en orden y con el consentimiento al final', function () {
    $vigentes = app(TextosLegalesVigentes::class)->vigentes(Municipalidad::factory()->create());

    expect(array_map(fn (TextoLegalRellenado $texto): ClaveTextoLegal => $texto->clave, $vigentes))->toBe(ClaveTextoLegal::cases())
        ->and(array_map(fn (TextoLegalRellenado $texto): string => $texto->version, $vigentes))->each->toBe('2026-12');
});

test('rellena la razón social y la huella es la del texto rellenado', function () {
    $municipalidad = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Socos']);

    $consentimiento = collect(app(TextosLegalesVigentes::class)->vigentes($municipalidad))
        ->firstOrFail(fn (TextoLegalRellenado $texto): bool => $texto->clave === ClaveTextoLegal::ConsentimientoDatos);

    expect($consentimiento->contenido)->toContain('Municipalidad Distrital de Socos')
        ->and($consentimiento->contenido)->not->toContain('{municipalidad}')
        ->and($consentimiento->sha256)->toBe(hash('sha256', $consentimiento->contenido))
        ->and($consentimiento->sha256)->not->toBe(TextoLegal::query()->findOrFail($consentimiento->id)->sha256);
});

test('una versión que ya empezó según la BD reemplaza a la anterior; una futura todavía no', function () {
    $empezada = otraVersionDeTexto(ClaveTextoLegal::DjNepotismo, '2027-01', 0);
    otraVersionDeTexto(ClaveTextoLegal::DjVeracidad, '2027-02', 3600);

    $porClave = collect(app(TextosLegalesVigentes::class)->vigentes(Municipalidad::factory()->create()))
        ->keyBy(fn (TextoLegalRellenado $texto): string => $texto->clave->value);

    expect($porClave['dj_nepotismo']->id)->toBe($empezada->id)
        ->and($porClave['dj_nepotismo']->version)->toBe('2027-01')
        ->and($porClave['dj_veracidad']->version)->toBe('2026-12');
});
