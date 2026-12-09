<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;

// FR-032 de punta a punta: publicar finales → reclamo fundado → corregir → acta 2 → escaneo →
// publicación 2. El panel no debe bloquear la nueva acta con «Esta etapa ya se publicó».

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1]);
    [$this->puesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    abrirLosFinales($this->convocatoria);

    $this->ganador = postulacionEnviadaEn($this->puesto);
    $this->accesitario = postulacionEnviadaEn($this->puesto);
    $this->tercero = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($this->ganador, 4500);
    evaluarConEntrevista($this->accesitario, 4000);
    evaluarConEntrevista($this->tercero, 3500);
});

/**
 * La etapa de finales del panel de evaluación, tal como la ve RRHH.
 *
 * @return array<string, mixed>
 */
function etapaDeFinalesDelPanel(): array
{
    $props = propsDeInertia(verEvaluacionComo(test()->rrhh, 'evaluacion.index', test()->convocatoria));

    return collect($props['etapas'])->firstWhere('etapa', 'finales');
}

test('con una corrección por reclamo fundado, RRHH genera el acta 2, sube su escaneo y publica de nuevo', function () {
    $finales = publicarLosFinales($this->convocatoria, $this->rrhh);
    vencerElPlazoDe($finales);

    // Sin cambios desde la publicación, todo sigue bloqueado.
    $antes = etapaDeFinalesDelPanel();

    expect($antes['puede']['generar_acta'])->toBeFalse()
        ->and($antes['motivos']['generar_acta'])->toBe('Esta etapa ya se publicó.')
        ->and($antes['puede']['publicar'])->toBeFalse();

    $reclamo = enContextoGlobal(fn (): Reclamo => Reclamo::factory()->fundado()->create([
        'tenant_id' => $this->convocatoria->tenant_id,
        'convocatoria_id' => $this->convocatoria->id,
        'publicacion_id' => $finales->id,
        'postulacion_id' => $this->tercero->id,
    ]));

    $filaDelTercero = function (): array {
        $props = propsDeInertia(verEvaluacionComo(test()->vocal, 'finales.index', test()->convocatoria));

        return collect($props['puestos'][0]['resultados'])->firstWhere('postulacion_id', test()->tercero->id);
    };
    $sinCorregir = $filaDelTercero();

    // La entrevista del tercero se corrige con el reclamo: 36,00 en vez de 35,00.
    $version = consultarSinAislamiento(fn (): int => Evaluacion::query()->where('postulacion_id', $this->tercero->id)->value('version'));
    $url = rutaDeEvaluacion('entrevista.update', $this->convocatoria, [$this->tercero->id]);
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($this->vocal)->put($url, [
        'version' => $version,
        'criterios' => ['experiencia' => '9.00', 'conocimiento' => '9.00', 'cultura' => '9.00', 'razonamiento' => '9.00'],
        'reclamo_id' => $reclamo->id,
    ])->assertSessionHasNoErrors();

    // En la tabla de finales el comité ve «Corregido por el reclamo» solo tras corregir.
    expect($sinCorregir['reclamo_fundado']['corregido'])->toBeFalse()
        ->and($filaDelTercero()['reclamo_fundado']['corregido'])->toBeTrue()
        ->and($filaDelTercero()['reclamo_fundado']['numero'])->toBe($reclamo->numeroVisible());

    // Con la corrección sin publicar, el panel habilita generar el acta rectificada.
    $despues = etapaDeFinalesDelPanel();

    expect($despues['reclamos']['fundados_sin_publicar'])->toBe(1)
        ->and($despues['puede']['generar_acta'])->toBeTrue()
        ->and($despues['motivos']['generar_acta'])->toBeNull()
        ->and($despues['puede']['publicar'])->toBeFalse();

    generarActaComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales'])->assertSessionHasNoErrors();
    $acta = ultimaActaDeEtapa($this->convocatoria, 'finales');

    expect($acta->numero)->toBe(2);

    $conActa = etapaDeFinalesDelPanel();

    expect($conActa['puede']['subir_escaneo'])->toBeTrue()
        ->and($conActa['puede']['publicar'])->toBeFalse();

    conEscaneoVerificado($acta);

    expect(etapaDeFinalesDelPanel()['puede']['publicar'])->toBeTrue();

    $plazo = plazoDeFinales();
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales', 'acta_id' => $acta->id, ...$plazo])->assertSessionHasNoErrors();

    $publicaciones = consultarSinAislamiento(fn () => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->where('etapa', 'finales')->orderBy('numero')->get());
    $segunda = $publicaciones[1];
    $filas = consultarSinAislamiento(fn () => ResultadoPublicado::query()->where('publicacion_id', $segunda->id)->get()->keyBy('postulacion_id'));

    expect($publicaciones)->toHaveCount(2)
        ->and($segunda->numero)->toBe(2)
        ->and($segunda->acta_id)->toBe($acta->id)
        // La 1 se conserva con sus filas.
        ->and(consultarSinAislamiento(fn (): int => ResultadoPublicado::query()->where('publicacion_id', $finales->id)->count()))->toBe(3)
        // Solo quien cambió puede reclamar de nuevo.
        ->and($filas[$this->tercero->id]->puede_reclamar)->toBeTrue()
        ->and($filas[$this->ganador->id]->puede_reclamar)->toBeFalse()
        ->and($filas[$this->accesitario->id]->puede_reclamar)->toBeFalse();

    // Publicada la 2, el panel vuelve a bloquear hasta un nuevo cambio.
    $final = etapaDeFinalesDelPanel();

    expect($final['puede']['generar_acta'])->toBeFalse()
        ->and($final['publicacion_vigente']['numero'])->toBe(2);
});
