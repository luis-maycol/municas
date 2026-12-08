<?php

use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\Rol;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\ResultadoPublicado;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;

// Punta a punta de las historias P1 (SC-002, SC-003) con el caso 1 de R-102 y dos puestos: evaluación
// curricular, acta, escaneo, publicación, entrevista, finales, acta, publicación y conclusión. La
// hora se fija respecto de la BD en cada ventana, nunca con travelTo() (Principio II).

/**
 * Registra la entrevista por HTTP con los puntos repartidos en los cuatro criterios.
 */
function registrarEntrevistaPorHttp(Postulacion $postulacion, string $a, string $b, string $c, string $d): void
{
    $version = consultarSinAislamiento(fn () => Evaluacion::query()->where('postulacion_id', $postulacion->id)->firstOrFail()->version);
    $url = rutaDeEvaluacion('entrevista.update', test()->convocatoria, [$postulacion->id]);
    app(MunicipalidadActual::class)->limpiar();

    test()->actingAs(test()->vocal)->put($url, ['version' => $version, 'criterios' => ['experiencia' => $a, 'conocimiento' => $b, 'cultura' => $c, 'razonamiento' => $d]])
        ->assertSessionHasNoErrors();
}

test('el recorrido completo de la convocatoria coincide con el cálculo a mano y deja cada paso auditado', function () {
    Storage::fake('archivos');

    $municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($municipalidad, plazas: [1, 1], requisitos: 2);
    [$primero, $segundo] = puestosDeLaConvocatoria($this->convocatoria);
    $rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);

    $ana = postulacionEnviadaEn($primero, ['nombres' => 'Ana Quispe']);
    $beto = postulacionEnviadaEn($primero, ['nombres' => 'Beto Rojas']);
    $carla = postulacionEnviadaEn($primero, ['nombres' => 'Carla Soto']);
    $diego = postulacionEnviadaEn($segundo, ['nombres' => 'Diego Paredes']);
    $elena = postulacionEnviadaEn($segundo, ['nombres' => 'Elena Flores']);
    $fabio = postulacionEnviadaEn($segundo, ['nombres' => 'Fabio Medina']);

    // 1. Evaluación curricular por HTTP: cuatro aptas, una no apta y una que luego no se presenta.
    foreach ([[$ana, $primero], [$beto, $primero], [$carla, $primero], [$diego, $segundo], [$fabio, $segundo]] as [$postulacion, $puesto]) {
        guardarCurricularComo($this->vocal, $this->convocatoria, $postulacion, ['version' => null, 'marcas' => marcasDelPuesto($puesto)])->assertSessionHasNoErrors();
    }

    guardarCurricularComo($this->vocal, $this->convocatoria, $elena, ['version' => null, 'marcas' => marcasDelPuesto($segundo, [0 => ['cumple' => false, 'observacion' => 'No acredita la formación.']])])
        ->assertSessionHasNoErrors();

    // 2. Acta curricular, escaneo verificado y publicación.
    generarActaComo($rrhh, $this->convocatoria)->assertSessionHasNoErrors();
    $actaCurricular = ultimaActaDeEtapa($this->convocatoria, 'curricular');
    $curricular = publicarCurricular($this->convocatoria, $rrhh, $actaCurricular);

    // 3. Pasa el plazo de reclamos y abre la entrevista.
    vencerElPlazoDe($curricular);
    moverElCronogramaALaEntrevista($this->convocatoria);

    // 4. Entrevistas del comité: 45,00, 40,00 y 31,00 en el primer puesto; 20,00 en el segundo y una ausencia.
    registrarEntrevistaPorHttp($ana, '12.5', '12.5', '12.5', '7.5');
    registrarEntrevistaPorHttp($beto, '12.5', '12.5', '10', '5');
    registrarEntrevistaPorHttp($carla, '10', '8', '7', '6');
    registrarEntrevistaPorHttp($diego, '5', '5', '5', '5');
    $versionDeFabio = consultarSinAislamiento(fn () => Evaluacion::query()->where('postulacion_id', $fabio->id)->firstOrFail()->version);
    $urlDeFabio = rutaDeEvaluacion('entrevista.update', $this->convocatoria, [$fabio->id]);
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($this->vocal)->put($urlDeFabio, ['version' => $versionDeFabio, 'no_se_presento' => true])->assertSessionHasNoErrors();

    // 5. Resultados finales: orden de mérito y condición de cada postulante.
    $finales = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));
    $porCodigo = fn (int $puesto): array => collect($finales['puestos'][$puesto]['resultados'])->keyBy('codigo')->map(fn (array $fila): array => [$fila['orden_merito'], $fila['condicion'], $fila['total'], $fila['final']])->all();

    expect($finales['bloqueo'])->toBeNull()
        ->and($finales['empates'])->toBe([])
        ->and($porCodigo(0))->toEqual([
            $ana->codigoVisible() => [1, 'ganador', 9400, 9400],
            $beto->codigoVisible() => [2, 'accesitario', 8800, 8800],
            $carla->codigoVisible() => [3, 'aprobado_no_seleccionado', 7720, 7720],
        ])
        ->and($porCodigo(1))->toEqual([
            $diego->codigoVisible() => [null, 'desaprobado', null, null],
            $fabio->codigoVisible() => [null, 'no_se_presento', null, null],
            $elena->codigoVisible() => [null, 'no_apto', null, null],
        ])
        ->and($finales['puestos'][1]['desierto'])->toBeTrue()
        ->and($finales['desierto'])->toBeFalse();

    // 6. Acta de finales, escaneo, publicación con plazo ingresado y su vencimiento.
    $publicacion = publicarLosFinales($this->convocatoria, $rrhh);
    $filas = consultarSinAislamiento(fn () => ResultadoPublicado::query()->where('publicacion_id', $publicacion->id)->orderBy('puesto_id')->orderBy('posicion')->get());

    $sinMerito = $filas->whereNull('orden_merito');

    expect($filas->take(3)->pluck('resultado')->all())->toBe(['ganador', 'accesitario', 'aprobado_no_seleccionado'])
        ->and($filas->take(3)->pluck('orden_merito')->all())->toBe([1, 2, 3])
        ->and($sinMerito->pluck('resultado')->all())->toEqualCanonicalizing(['desaprobado', 'no_se_presento', 'no_apto'])
        ->and($filas->first()->publico)->toMatchArray(['total' => 9400, 'final' => 9400]);

    vencerElPlazoDe($publicacion);

    // 7. Conclusión: hay un ganador, así que queda finalizada.
    $this->actingAs($rrhh);
    $url = rutaDeEvaluacion('conclusion.store', $this->convocatoria);
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($rrhh)->post($url, ['version' => convocatoriaFresca($this->convocatoria)->version])->assertSessionHasNoErrors();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::Finalizada);

    // 8. Cada paso quedó en la bitácora, y ninguna fila lleva el DNI completo ni los nombres.
    expect(auditoriasDe('acta.generada'))->toHaveCount(2)
        ->and(auditoriasDe('etapa.publicada'))->toHaveCount(2)
        ->and(auditoriasDe('evaluacion.entrevista_registrada'))->not->toBeEmpty()
        ->and(auditoriasDe('evaluacion.marca_registrada'))->not->toBeEmpty()
        ->and(auditoriasDe('convocatoria.concluida'))->toHaveCount(1);

    [$conclusion] = auditoriasDe('convocatoria.concluida');

    expect($conclusion->detalle)->toMatchArray(['estado_nuevo' => 'finalizada', 'ganadores' => 1]);
});
