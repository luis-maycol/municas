<?php

use App\Enums\CargoComite;
use App\Enums\EstadoCurricular;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Services\GeneradorDeActa;
use App\Services\MunicipalidadActual;
use App\Services\RenderizadorDePdf;
use Illuminate\Support\Facades\Storage;

// Contenido del acta (FR-020, R-104): se lee del HTML de la vista y de los bytes del PDF. Solo
// usa la instantánea congelada de `actas.resultados`.

beforeEach(function () {
    Storage::fake('archivos');
    Storage::fake(config()->string('filesystems.default'));

    $this->municipalidad = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Carmen Alto', 'logo_ruta' => 'logos/carmen-alto.png']);
    Storage::disk(config()->string('filesystems.default'))->put('logos/carmen-alto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, ['codigo' => 'CAS N.° 004-2026-MDCA']);
    $this->puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->presidente = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
});

/**
 * Acta generada con una apta y una no apta, y el generador con la municipalidad actual fijada.
 *
 * @return array{0: Acta, 1: GeneradorDeActa}
 */
function actaConGenerador(): array
{
    [$acta] = convocatoriaConActa(test()->convocatoria, test()->presidente);
    app(MunicipalidadActual::class)->establecer(test()->municipalidad);

    return [Acta::query()->with('municipalidad')->findOrFail($acta->id), app(GeneradorDeActa::class)];
}

test('el HTML trae la municipalidad con su logo, la convocatoria, la etapa, la fecha de Lima y una tabla por puesto', function () {
    enContextoGlobal(fn () => Puesto::factory()->de($this->convocatoria)->create(['cargo' => 'Chofer', 'plazas' => 2, 'orden' => 5]));
    [$acta, $generador] = actaConGenerador();
    $html = $generador->html($acta);
    $fechaDeLima = $acta->generada_en->setTimezone('America/Lima')->format('d/m/Y H:i');

    expect($html)->toContain('Municipalidad Distrital de Carmen Alto')
        ->and($html)->toContain('src="data:image/png;base64,')
        ->and($html)->toContain('CAS N.° 004-2026-MDCA')
        ->and($html)->toContain('Evaluación curricular')
        ->and($html)->toContain($fechaDeLima.' (hora de Lima)')
        ->and($html)->toContain('Acta N.°')
        ->and(substr_count($html, '<table class="resultados">'))->toBe(1)
        ->and($html)->toContain('Puesto 1 · 1 plaza')
        ->and($html)->toContain('Chofer · 2 plazas')
        ->and($html)->toContain('Sin postulaciones enviadas.');
});

test('cada fila lleva código, nombres, DNI parcial, «Apto» o «No apto» y las observaciones de los requisitos no cumplidos', function () {
    [$acta, $generador] = actaConGenerador();
    $html = $generador->html($acta);

    expect($html)->toContain('Postulante 1')
        ->and($html)->toContain('Postulante 2')
        ->and($html)->toContain('****')
        ->and($html)->toContain('<strong>Apto</strong>')
        ->and($html)->toContain('<strong>No apto</strong>')
        ->and($html)->toContain('No acredita el requisito.')
        ->and($html)->toContain('<thead>');
});

test('el bloque de firmas lista nombre, cargo y resolución de cada miembro vigente al generar, con la huella completa y el pie', function () {
    $reemplazado = miembroVigenteDelComite($this->convocatoria, Rol::Evaluador, CargoComite::Secretario, reemplazado: true);
    [$acta, $generador] = actaConGenerador();
    $html = $generador->html($acta);

    expect($html)->toContain(e($this->presidente->name))
        ->and($html)->toContain('Presidente')
        ->and($html)->toContain(e($this->vocal->name))
        ->and($html)->toContain('Vocal')
        ->and($html)->toContain('Resolución ')
        ->and($html)->not->toContain(e($reemplazado->name))
        ->and($html)->toContain($acta->huella_resultados)
        ->and($generador->pie($acta))->toBe('Acta Evaluación curricular N.° 1 — huella '.substr($acta->huella_resultados, 0, 12))
        ->and(RenderizadorDePdf::textoDelPie($generador->pie($acta)))->toContain('Página {PAGE_NUM} de {PAGE_COUNT}');
});

test('un nombre con apóstrofo sale escapado en el bloque de firmas, nunca sin escapar', function () {
    enContextoGlobal(fn () => $this->vocal->forceFill(['name' => "José D'Ángelo"])->save());
    [$acta, $generador] = actaConGenerador();
    $html = $generador->html($acta);

    expect($html)->toContain('José D&#039;Ángelo')
        ->and($html)->toContain(e("José D'Ángelo"))
        ->and($html)->not->toContain("José D'Ángelo");
});

test('solo lee la instantánea congelada: cambiar las tablas vivas no cambia el acta ya generada', function () {
    [$acta, $generador] = actaConGenerador();
    $antes = $generador->html($acta);

    enContextoGlobal(function (): void {
        $this->puesto->forceFill(['cargo' => 'Cargo renombrado'])->save();
        $this->vocal->forceFill(['name' => 'Otro nombre'])->save();
        Evaluacion::query()->update(['estado_curricular' => EstadoCurricular::NoApta]);
        MarcaRequisito::query()->update(['cumple' => false, 'observacion' => 'Cambio posterior.']);
    });
    app(MunicipalidadActual::class)->establecer($this->municipalidad->refresh());
    $despues = $generador->html(Acta::query()->with('municipalidad')->findOrFail($acta->id));

    expect($despues)->toBe($antes)
        ->and($despues)->not->toContain('Cargo renombrado')
        ->and($despues)->not->toContain('Cambio posterior.');
});

test('el PDF es un PDF A4 de varias páginas cuando hay muchas postulaciones', function () {
    [$acta, $generador] = actaConGenerador();
    $filas = [];

    for ($numero = 1; $numero <= 9; $numero++) {
        $filas[] = [
            'postulacion_id' => $numero,
            'codigo' => sprintf('%010d', $numero),
            'nombres' => "Postulante número {$numero}",
            'dni_parcial' => '****1234',
            'resultado' => $numero % 3 === 0 ? 'no_apta' : 'apta',
            'requisitos' => [['requisito_id' => 1, 'grupo' => 'formacion', 'texto' => 'Título', 'cumple' => $numero % 3 !== 0, 'observacion' => $numero % 3 === 0 ? 'No presenta el título profesional.' : null]],
            'bonificaciones' => [],
        ];
    }

    $grande = enContextoGlobal(fn (): Acta => Acta::factory()->de($this->convocatoria)->create([
        'numero' => 2,
        'resultados' => [...$acta->resultados, 'puestos' => [['id' => $this->puesto->id, 'cargo' => 'Puesto 1', 'plazas' => 1, 'resultados' => $filas]]],
    ]));
    app(MunicipalidadActual::class)->establecer($this->municipalidad);
    $pdf = $generador->pdf(Acta::query()->with('municipalidad')->findOrFail($grande->id));

    expect($pdf)->toStartWith('%PDF-')
        ->and(preg_match_all('#/Type\s*/Page[^s]#', $pdf))->toBeGreaterThan(1)
        ->and(preg_match('#/MediaBox\s*\[\s*0(\.0+)?\s+0(\.0+)?\s+595\.\d+\s+841\.\d+\s*\]#', $pdf))->toBe(1);
});

test('la huella SHA-256 va en un solo bloque que no se parte entre páginas: etiqueta y valor juntos', function () {
    [$acta, $generador] = actaConGenerador();
    $html = $generador->html($acta);

    preg_match('/<div class="huella">(.*?)<\/div>\s*<div class="nota">/s', $html, $bloque);

    expect($bloque)->not->toBeEmpty()
        ->and($bloque[1])->toContain('Huella de los resultados (SHA-256)')
        ->and($bloque[1])->toContain($acta->huella_resultados)
        // La etiqueta nunca queda sola al pie de una página y el bloque entero se mantiene unido.
        ->and($html)->toMatch('/\.huella\s*\{[^}]*page-break-inside:\s*avoid/')
        ->and($html)->toMatch('/\.huella \.etiqueta\s*\{[^}]*page-break-after:\s*avoid/');
});

test('el acta de los finales trae la columna Curricular, los pesos de cada etapa y los puntajes', function () {
    abrirLosFinales($this->convocatoria);
    $postulacion = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($postulacion, 4500);

    generarActaComo($this->presidente, $this->convocatoria, ['etapa' => 'finales'])->assertSessionHasNoErrors();
    $id = ultimaActaDeEtapa($this->convocatoria, 'finales')->id;
    app(MunicipalidadActual::class)->establecer($this->municipalidad);
    $acta = Acta::query()->with('municipalidad')->findOrFail($id);
    $html = app(GeneradorDeActa::class)->html($acta);

    expect($html)->toContain('Curricular (40 %)')
        ->and($html)->toContain('Entrevista (60 %)')
        ->and($html)->toContain('Pesos de las etapas')
        ->and($acta->resultados['pesos'])->toBe(['curricular' => 40, 'entrevista' => 60])
        ->and($html)->toContain('100,00')
        ->and($html)->toContain('45,00');
});

test('cuando el comité cabe en la página 1 y la huella no, solo la huella pasa a la siguiente página', function () {
    $pdftotext = collect(['C:\Program Files\Git\mingw64\bin\pdftotext.exe', '/usr/bin/pdftotext', '/mingw64/bin/pdftotext'])->first(fn (string $ruta): bool => is_file($ruta));

    if ($pdftotext === null) {
        $this->markTestSkipped('pdftotext no está disponible para leer el PDF.');
    }

    [$acta, $generador] = actaConGenerador();
    $filas = [];

    for ($numero = 1; $numero <= 9; $numero++) {
        $filas[] = ['postulacion_id' => $numero, 'codigo' => sprintf('%010d', $numero), 'nombres' => "Postulante {$numero}", 'dni_parcial' => '****1234', 'resultado' => 'apta', 'requisitos' => [], 'bonificaciones' => []];
    }

    $ajustada = enContextoGlobal(fn (): Acta => Acta::factory()->de($this->convocatoria)->create([
        'numero' => 2,
        'resultados' => [...$acta->resultados, 'puestos' => [['id' => $this->puesto->id, 'cargo' => 'Puesto 1', 'plazas' => 1, 'resultados' => $filas]]],
    ]));
    app(MunicipalidadActual::class)->establecer($this->municipalidad);
    $archivo = tempnam(sys_get_temp_dir(), 'acta').'.pdf';
    file_put_contents($archivo, $generador->pdf(Acta::query()->with('municipalidad')->findOrFail($ajustada->id)));
    $pagina = fn (int $numero): string => (string) shell_exec(sprintf('"%s" -f %d -l %d "%s" - 2>%s', $pdftotext, $numero, $numero, $archivo, PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'));
    $primera = $pagina(1);
    $segunda = $pagina(2);
    unlink($archivo);

    expect($primera)->toContain('Presidente')
        ->and($primera)->not->toContain('Huella de los resultados')
        ->and($segunda)->toContain('Huella de los resultados (SHA-256)')
        ->and($segunda)->toContain($ajustada->huella_resultados);
});
