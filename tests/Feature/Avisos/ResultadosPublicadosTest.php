<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\ResultadoPublicado;
use App\Models\User;
use App\Notifications\ResultadosPublicados;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T594: ResultadosPublicados, el job AvisarResultadosPublicados y su despacho
// en PublicarEtapa. La primera publicación avisa a todas sus filas (también a los «No apto» de los
// finales); una nueva, solo a quienes cambió (`puede_reclamar`) (FR-002, FR-003, R-120).

beforeEach(function () {
    Storage::fake('archivos');
    Notification::fake();

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
});

/**
 * Publica la curricular con dos postulaciones (la primera apta y la segunda no apta) y deja en la
 * prueba la publicación y los dos postulantes.
 */
function curricularPublicadaParaAvisos(): Publicacion
{
    $test = test();
    [$acta, $test->apto, $test->noApto] = dosEvaluadasConActa($test->convocatoria, $test->rrhh);
    $test->publicacion = publicarCurricular($test->convocatoria, $test->rrhh, $acta);

    return $test->publicacion;
}

/**
 * Corrige con un reclamo fundado la marca de la postulación no apta, con la curricular ya fuera de
 * su ventana (como la US5 de la 006).
 */
function corregirLaNoAptaParaAvisos(): void
{
    $test = test();
    $ahora = horaDeLaBd();
    moverCronograma($test->convocatoria, ['curricular_inicio_en' => $ahora->subHours(3), 'curricular_fin_en' => $ahora->subHour()]);
    $reclamo = crearReclamoDe($test->noApto, $test->publicacion, estado: 'fundado');
    $postulacion = consultarSinAislamiento(fn (): Postulacion => Postulacion::query()->where('postulante_id', $test->noApto->id)->firstOrFail());
    $evaluacion = consultarSinAislamiento(fn (): Evaluacion => Evaluacion::query()->where('postulacion_id', $postulacion->id)->firstOrFail());

    guardarCurricularComo($test->vocal, $test->convocatoria, $postulacion, [
        'version' => $evaluacion->version,
        'marcas' => marcasDelPuesto($test->puesto),
        'reclamo_id' => $reclamo->id,
    ])->assertSessionHasNoErrors();
}

/**
 * Genera la siguiente acta de la curricular con su escaneo verificado.
 */
function actaNuevaParaAvisos(): Acta
{
    generarActaComo(test()->rrhh, test()->convocatoria)->assertSessionHasNoErrors();
    $acta = ultimaActaDe(test()->convocatoria);
    conEscaneoVerificado($acta);

    return $acta;
}

/**
 * Asunto y líneas del correo que recibió esa cuenta por esa publicación.
 */
function textoDelAvisoDeResultados(User $usuario, int $publicacionId): string
{
    $aviso = Notification::sent($usuario, ResultadosPublicados::class, fn (ResultadosPublicados $aviso): bool => $aviso->publicacionId === $publicacionId)->sole();
    $correo = $aviso->toMail($usuario);

    return implode("\n", [$correo->subject, ...$correo->introLines, ...$correo->outroLines]);
}

test('la primera publicación curricular avisa una vez a cada postulación con fila publicada', function () {
    $publicacion = curricularPublicadaParaAvisos();
    $filas = consultarSinAislamiento(fn (): int => ResultadoPublicado::query()->where('publicacion_id', $publicacion->id)->count());

    foreach ([$this->apto, $this->noApto] as $postulante) {
        Notification::assertSentToTimes($postulante->user, ResultadosPublicados::class, 1);
        Notification::assertSentTo($postulante->user, ResultadosPublicados::class, fn (ResultadosPublicados $aviso): bool => $aviso->tenantId === $this->municipalidad->id
            && $aviso->publicacionId === $publicacion->id
            && $aviso->postulacionId === postulacionDe($postulante, $this->convocatoria)->id);
    }

    expect($filas)->toBe(2);
    Notification::assertSentTimes(ResultadosPublicados::class, 2);
});

test('la primera publicación de los finales también avisa a los «No apto», que no pueden reclamar', function () {
    abrirLosFinales($this->convocatoria);
    $ganadora = postulacionEnviadaEn($this->puesto);
    $noApta = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($ganadora, 4500);
    evaluarPostulacionComo($noApta, 'noApta');

    $publicacion = publicarLosFinales($this->convocatoria, $this->rrhh);
    $noPuedeReclamar = consultarSinAislamiento(fn (): bool => ResultadoPublicado::query()->where('publicacion_id', $publicacion->id)->where('postulacion_id', $noApta->id)->value('puede_reclamar'));

    expect($noPuedeReclamar)->toBeFalse();

    foreach ([$ganadora, $noApta] as $postulacion) {
        $cuenta = consultarSinAislamiento(fn (): User => $postulacion->postulante()->firstOrFail()->user()->firstOrFail());
        Notification::assertSentTo($cuenta, ResultadosPublicados::class, fn (ResultadosPublicados $aviso): bool => $aviso->publicacionId === $publicacion->id);
    }
});

test('una nueva publicación con una corrección avisa solo a quien cambió', function () {
    curricularPublicadaParaAvisos();
    corregirLaNoAptaParaAvisos();
    $acta = actaNuevaParaAvisos();

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...plazoDeFinales()])->assertSessionHasNoErrors();
    $segunda = consultarSinAislamiento(fn (): Publicacion => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->where('numero', 2)->firstOrFail());

    Notification::assertSentTo($this->noApto->user, ResultadosPublicados::class, fn (ResultadosPublicados $aviso): bool => $aviso->publicacionId === $segunda->id);
    Notification::assertNotSentTo($this->apto->user, ResultadosPublicados::class, fn (ResultadosPublicados $aviso): bool => $aviso->publicacionId === $segunda->id);
    Notification::assertSentTimes(ResultadosPublicados::class, 3);

    expect(textoDelAvisoDeResultados($this->noApto->user, $segunda->id))->toContain('Actualizado')
        ->and(textoDelAvisoDeResultados($this->noApto->user, $this->publicacion->id))->not->toContain('Actualizado');
});

test('una nueva publicación sin cambios no avisa a nadie', function () {
    curricularPublicadaParaAvisos();
    // Otro miembro del comité cambia el acta (el bloque de firmas) sin cambiar ningún resultado.
    miembroDelPanel($this->convocatoria, Rol::Evaluador, CargoComite::Secretario);
    $acta = actaNuevaParaAvisos();

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id])->assertSessionHasNoErrors();

    expect(consultarSinAislamiento(fn (): int => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->count()))->toBe(2);
    Notification::assertSentTimes(ResultadosPublicados::class, 2);
});

test('publicar otra vez con la misma acta devuelve la existente y no avisa de nuevo', function () {
    $publicacion = curricularPublicadaParaAvisos();

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $publicacion->acta_id])->assertSessionHasNoErrors();

    Notification::assertSentTimes(ResultadosPublicados::class, 2);
});

test('no avisa a las postulaciones de otra convocatoria ni de otra municipalidad', function () {
    $otraDeLaMisma = postulacionEnviadaEn(puestosDeLaConvocatoria(convocatoriaEnEvaluacion($this->municipalidad))[0]);
    $deOtraMunicipalidad = postulacionEnviadaEn(puestosDeLaConvocatoria(convocatoriaEnEvaluacion(Municipalidad::factory()->create()))[0]);

    curricularPublicadaParaAvisos();

    foreach ([$otraDeLaMisma, $deOtraMunicipalidad] as $postulacion) {
        Notification::assertNotSentTo(consultarSinAislamiento(fn (): User => $postulacion->postulante()->firstOrFail()->user()->firstOrFail()), ResultadosPublicados::class);
    }

    Notification::assertSentTimes(ResultadosPublicados::class, 2);
});

/**
 * Texto del aviso de esa publicación después de fijar su plazo (UTC; nulo = sin plazo), leído como en la cola.
 */
function avisoConPlazo(Publicacion $publicacion, ?string $inicioUtc, ?string $finUtc): string
{
    enContextoGlobal(fn () => Publicacion::query()->whereKey($publicacion->id)->update(['reclamos_inicio_en' => $inicioUtc, 'reclamos_fin_en' => $finUtc]));
    $aviso = new ResultadosPublicados(test()->municipalidad->id, postulacionDe(test()->apto, test()->convocatoria)->id, $publicacion->id);
    $correo = $aviso->toMail(test()->apto->user);

    return implode("\n", [$correo->subject, ...$correo->introLines, ...$correo->outroLines]);
}

test('el texto lleva la etapa y el plazo de reclamos con inicio y fin, y lo omite si la publicación no tiene plazo', function () {
    $publicacion = curricularPublicadaParaAvisos();

    // Mismo cálculo que `textoPlazoPorAbrir()` de la pantalla del postulante: fin menos un segundo, en hora de Lima.
    expect(avisoConPlazo($publicacion, '2026-12-10 13:00:00', '2026-12-10 17:00:00'))
        ->toContain("Resultados publicados · {$this->convocatoria->codigo}")
        ->toContain('Evaluación curricular')
        ->toContain('El plazo para reclamar abre el 10/12/2026 a las 08:00 y cierra el 10/12/2026 a las 11:59:59 (hora de Lima).');

    expect(avisoConPlazo($publicacion, null, null))
        ->toContain('Evaluación curricular')
        ->not->toContain('reclamar')
        ->not->toContain('reclamo');
});

test('con un fin de plazo que tiene segundos, el correo dice la misma hora que la pantalla', function (string $inicioUtc, string $finUtc, string $esperado) {
    $publicacion = curricularPublicadaParaAvisos();

    expect(avisoConPlazo($publicacion, $inicioUtc, $finUtc))->toContain($esperado);
})->with([
    // Fin guardado con segundos y microsegundos: la pantalla resta un segundo (`Date.parse(fin) - 1000`).
    'fin con segundos' => ['2026-12-09 02:44:13.051447', '2026-12-10 03:44:13.051447', 'El plazo para reclamar abre el 08/12/2026 a las 21:44 y cierra el 09/12/2026 a las 22:44:12 (hora de Lima).'],
    // A medianoche de Lima, el último segundo es del día anterior (mismo caso que plazo-de-reclamos.test.ts).
    'fin a medianoche' => ['2026-12-10 13:00:00', '2026-12-11 05:00:00', 'El plazo para reclamar abre el 10/12/2026 a las 08:00 y cierra el 10/12/2026 a las 23:59:59 (hora de Lima).'],
]);
