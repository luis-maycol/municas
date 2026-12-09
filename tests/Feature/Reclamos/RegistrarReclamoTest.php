<?php

use App\Enums\CargoComite;
use App\Enums\EstadoMunicipalidad;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;

// Reclamos con la hora de la BD (FR-029, FR-030, FR-041, SC-004, R-108): la sentencia
// `INSERT ... SELECT` decide el plazo; el intervalo es [inicio, fin) y las pruebas fijan las fechas
// respecto de `SELECT CURRENT_TIMESTAMP(6)`, nunca con `travelTo()`.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    miembroDelPanel($this->convocatoria);
    [$acta, $this->apto, $this->noApto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    $this->publicacion = publicarCurricular($this->convocatoria, $this->rrhh, $acta);
});

/**
 * Reclamos de la convocatoria, leídos sin aislamiento.
 */
function reclamosDeLaConvocatoria(): int
{
    return consultarSinAislamiento(fn (): int => Reclamo::query()->count());
}

test('con el plazo abierto se acepta, con la hora de la BD y el número del reclamo; travelTo no cambia el resultado', function () {
    abrirElPlazoDeReclamos($this->publicacion, 5);
    $this->travelTo(now()->addYears(2));

    $antes = horaDeLaBd();
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors()->assertRedirect();
    $despues = horaDeLaBd();
    $reclamo = reclamoDe($this->publicacion, $this->noApto);

    expect($reclamo)->not->toBeNull()
        ->and($reclamo->estado->value)->toBe('presentado')
        ->and($reclamo->texto)->toContain('Pido que se revise')
        ->and($reclamo->presentado_en->between($antes->subSecond(), $despues->addSecond()))->toBeTrue()
        ->and($reclamo->numeroVisible())->toBe('Reclamo N.° '.str_pad((string) $reclamo->id, 6, '0', STR_PAD_LEFT));
});

test('con el fin del plazo igual a la hora de la BD se rechaza con el plazo en hora de Lima', function () {
    $ahora = horaDeLaBd();
    fijarPlazoDeReclamos($this->publicacion, $ahora->subHour(), $ahora);

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasErrors('plazo');

    $ultimo = $ahora->setTimezone('America/Lima')->subSecond();

    expect(session('errors')->first('plazo'))->toBe("Los reclamos se recibieron hasta las {$ultimo->format('H:i:s')} del {$ultimo->format('d/m/Y')}.")
        ->and(reclamosDeLaConvocatoria())->toBe(0);
});

test('antes del inicio del plazo también se rechaza y dice cuándo abre', function () {
    $ahora = horaDeLaBd();
    fijarPlazoDeReclamos($this->publicacion, $ahora->addHour(), $ahora->addHours(5));

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasErrors('plazo');

    $abre = $ahora->addHour()->setTimezone('America/Lima');

    expect(session('errors')->first('plazo'))->toContain('El plazo para reclamar abre el '.$abre->format('d/m/Y').' a las '.$abre->format('H:i'))
        ->and(reclamosDeLaConvocatoria())->toBe(0);
});

test('un segundo envío devuelve el reclamo ya presentado y una inserción duplicada directa viola el UNIQUE', function () {
    abrirElPlazoDeReclamos($this->publicacion);

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion, ['texto' => 'Otro texto distinto.'])->assertSessionHasNoErrors();

    $reclamo = reclamoDe($this->publicacion, $this->noApto);

    expect(reclamosDeLaConvocatoria())->toBe(1)
        ->and($reclamo->texto)->toContain('Pido que se revise');

    expect(fn () => crearReclamoDe($this->noApto, $this->publicacion))->toThrow(UniqueConstraintViolationException::class);
});

test('sin derecho a reclamar, con una publicación no vigente o de otra etapa sin fila del postulante da 422 en publicacion_id', function () {
    abrirElPlazoDeReclamos($this->publicacion);

    // Sin derecho: la fila congelada no deja reclamar.
    $codigo = consultarSinAislamiento(fn (): string => Postulacion::query()->where('postulante_id', $this->apto->id)->value('codigo'));
    consultarSinAislamiento(fn () => ResultadoPublicado::query()->where('publicacion_id', $this->publicacion->id)->where('codigo', $codigo)->update(['puede_reclamar' => false]));
    presentarReclamoComo($this->apto, $this->convocatoria, $this->publicacion)->assertSessionHasErrors('publicacion_id');
    expect(session('errors')->first('publicacion_id'))->toContain('no admite reclamos');

    // De otra etapa en la que no fue evaluado: no hay fila suya.
    $ahora = horaDeLaBd();
    $finales = enContextoGlobal(fn (): Publicacion => Publicacion::factory()->de($this->convocatoria)->conPlazo($ahora->subHour(), $ahora->addHour())->create(['etapa' => EtapaDeResultados::Finales, 'acta_id' => Acta::factory()->de($this->convocatoria)->create(['etapa' => EtapaDeResultados::Finales])->id]));
    presentarReclamoComo($this->noApto, $this->convocatoria, $finales)->assertSessionHasErrors('publicacion_id');

    // Una publicación posterior de la misma etapa deja la primera sin vigencia.
    enContextoGlobal(fn () => Publicacion::factory()->de($this->convocatoria)->conPlazo($ahora->subHour(), $ahora->addHour())->create(['etapa' => EtapaDeResultados::Curricular, 'numero' => 2, 'acta_id' => Acta::factory()->de($this->convocatoria)->create(['numero' => 2])->id]));
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasErrors('publicacion_id');
    expect(session('errors')->first('publicacion_id'))->toContain('ya fueron reemplazados')
        ->and(reclamosDeLaConvocatoria())->toBe(0);
});

test('el texto vacío o de más de 3 000 caracteres da 422 y el texto se guarda tal cual, como texto plano', function () {
    abrirElPlazoDeReclamos($this->publicacion);

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion, ['texto' => ''])->assertSessionHasErrors('texto');
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion, ['texto' => str_repeat('a', 3001)])->assertSessionHasErrors('texto');
    expect(reclamosDeLaConvocatoria())->toBe(0);

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion, ['texto' => str_repeat('ñ', 3000).''])->assertSessionHasNoErrors();
    expect(mb_strlen(reclamoDe($this->publicacion, $this->noApto)->texto))->toBe(3000);

    presentarReclamoComo($this->apto, $this->convocatoria, $this->publicacion, ['texto' => '<script>alert(1)</script> & <b>negrita</b>'])->assertSessionHasNoErrors();
    expect(reclamoDe($this->publicacion, $this->apto)->texto)->toBe('<script>alert(1)</script> & <b>negrita</b>');
});

test('con la municipalidad suspendida el postulante sí reclama dentro del plazo', function () {
    abrirElPlazoDeReclamos($this->publicacion);
    enContextoGlobal(fn () => Municipalidad::query()->whereKey($this->municipalidad->id)->update(['estado' => EstadoMunicipalidad::Suspendida]));

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();

    expect(reclamoDe($this->publicacion, $this->noApto))->not->toBeNull();
});

test('se audita reclamo.presentado y reclamo.rechazado_por_plazo con el código y sin datos personales', function () {
    $ahora = abrirElPlazoDeReclamos($this->publicacion);

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
    fijarPlazoDeReclamos($this->publicacion, $ahora->subHours(3), $ahora->subHour());
    presentarReclamoComo($this->apto, $this->convocatoria, $this->publicacion)->assertSessionHasErrors('plazo');

    [$presentado] = auditoriasDe('reclamo.presentado');
    [$rechazado] = auditoriasDe('reclamo.rechazado_por_plazo');

    expect($presentado->detalle)->toHaveKeys(['codigo', 'etapa', 'publicacion_numero'])
        ->and(json_encode($presentado->detalle))->not->toContain('Postulante')->not->toContain('Pido que se revise')
        ->and($rechazado->detalle['etapa'])->toBe('curricular')
        ->and(json_encode($rechazado->detalle))->not->toContain('Postulante');
});

test('la ruta del reclamo lleva throttle de 10 por minuto', function () {
    abrirElPlazoDeReclamos($this->publicacion);

    foreach (range(1, 10) as $intento) {
        presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion, ['texto' => ''])->assertSessionHasErrors('texto');
    }

    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertStatus(429);
});
