<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoAviso;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Models\User;
use App\Notifications\AvisoAlPostulante;
use App\Notifications\ConvocatoriaConcluida;
use App\Notifications\PostulacionRecibida;
use App\Notifications\ReclamoResuelto;
use App\Notifications\ResultadosPublicados;
use Illuminate\Support\Facades\Route;

// Rojo esperado hasta T596: las cuatro notificaciones. Ningún correo lleva DNI, nombres,
// puntajes, observaciones, textos de reclamo o respuesta ni otra municipalidad; cada uno lleva su
// municipalidad, el código, el asunto «<hito> · <código>» y un enlace absoluto a una página con
// sesión de postulante, sin tokens (FR-006, FR-007, FR-012, FR-013, SC-002, R-121).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Prueba Avisos']);
    $this->ajena = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Provincial Ajena Reservada']);
    convocatoriaEnEvaluacion($this->ajena);

    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->postulacion = postulacionEnviadaEn($puesto, ['dni' => '45678912', 'nombres' => 'Rosa Elvira Quispe Mamani']);
    $this->usuario = consultarSinAislamiento(fn (): User => $this->postulacion->postulante()->firstOrFail()->user()->firstOrFail());
    enContextoGlobal(fn () => User::query()->whereKey($this->usuario->id)->update(['name' => 'Rosa Elvira Quispe Mamani', 'email' => 'rosa.quispe.reservado@example.com']));
    $this->usuario->refresh();

    $ahora = horaDeLaBd();
    $this->publicacion = enContextoGlobal(function () use ($ahora): Publicacion {
        Evaluacion::factory()->de($this->postulacion)->noApta('Observación reservada: falta el título colegiado.')->create();
        $publicacion = Publicacion::factory()->de($this->convocatoria)->conPlazo($ahora->addHour(), $ahora->addDay())->create(['etapa' => 'curricular']);
        ResultadoPublicado::factory()->de($publicacion, $this->postulacion)->create([
            'nombres' => 'Rosa Elvira Quispe Mamani',
            'dni_parcial' => '****8912',
            'resultado' => 'no_apta',
            'orden_merito' => 7,
            'publico' => ['curricular' => 9137, 'total' => 9137],
            'detalle' => ['requisitos' => [['descripcion' => 'Título', 'cumple' => false, 'observacion' => 'Observación reservada: falta el título colegiado.']], 'bonificaciones' => []],
        ]);

        return $publicacion;
    });
    $this->reclamo = enContextoGlobal(fn (): Reclamo => Reclamo::factory()->fundado('Respuesta reservada del comité evaluador.')->create([
        'tenant_id' => $this->municipalidad->id,
        'convocatoria_id' => $this->convocatoria->id,
        'publicacion_id' => $this->publicacion->id,
        'postulacion_id' => $this->postulacion->id,
        'texto' => 'Texto reservado del reclamo presentado.',
    ]));
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->convocatoria->id)->update(['estado' => EstadoConvocatoria::Finalizada]));
});

/**
 * Las cuatro notificaciones de la postulación de la prueba, con la ruta a la que debe llevar su botón.
 *
 * @return array<string, array{0: AvisoAlPostulante, 1: string}>
 */
function avisosDeLaPrueba(): array
{
    $test = test();
    $resultados = route('postulacion.resultados.show', [$test->municipalidad->slug, $test->convocatoria->id]);
    $postulaciones = route('postulante.postulaciones.index');

    return [
        TipoAviso::PostulacionRecibida->value => [new PostulacionRecibida($test->municipalidad->id, $test->postulacion->id), $postulaciones],
        TipoAviso::ResultadosPublicados->value => [new ResultadosPublicados($test->municipalidad->id, $test->postulacion->id, $test->publicacion->id), $resultados],
        TipoAviso::ReclamoResuelto->value => [new ReclamoResuelto($test->municipalidad->id, $test->postulacion->id, $test->reclamo->id), $resultados],
        TipoAviso::ConvocatoriaConcluida->value => [new ConvocatoriaConcluida($test->municipalidad->id, $test->postulacion->id, $test->convocatoria->id), $postulaciones],
    ];
}

test('ningún correo renderizado lleva DNI, nombres, puntajes, observaciones, textos del reclamo ni otra municipalidad', function () {
    foreach (avisosDeLaPrueba() as $tipo => [$aviso]) {
        $html = (string) $aviso->toMail($this->usuario)->render();

        expect($html, $tipo)
            ->toContain('Municipalidad Distrital de Prueba Avisos')
            ->toContain(e($this->convocatoria->codigo))
            ->not->toContain('45678912')
            ->not->toContain('****8912')
            ->not->toContain('Rosa')
            ->not->toContain('Quispe')
            ->not->toContain('rosa.quispe.reservado')
            ->not->toContain('91,37')
            ->not->toContain('91.37')
            ->not->toContain('Observación reservada')
            ->not->toContain('Texto reservado del reclamo')
            ->not->toContain('Respuesta reservada')
            ->not->toContain('Ajena Reservada');
    }
});

test('los cuatro avisos terminan con el pie de mensaje automático, después del botón', function () {
    foreach (avisosDeLaPrueba() as $tipo => [$aviso]) {
        $correo = $aviso->toMail($this->usuario);

        expect($correo->outroLines, $tipo)->not->toBeEmpty()
            ->and(end($correo->outroLines))->toBe('Mensaje automático de MuniCAS. No se reciben respuestas en esta dirección.');
    }
});

test('«Postulación recibida» nombra la convocatoria, su objeto entre comillas latinas y la municipalidad, con punto final', function () {
    $correo = (new PostulacionRecibida($this->municipalidad->id, $this->postulacion->id))->toMail($this->usuario);

    expect($correo->introLines[0])->toBe("Se recibió la postulación a la convocatoria {$this->convocatoria->codigo}, «{$this->convocatoria->objeto}», de la Municipalidad Distrital de Prueba Avisos.");
});

test('el asunto es «<hito> · <código>»', function () {
    foreach (avisosDeLaPrueba() as $tipo => [$aviso]) {
        expect($aviso->toMail($this->usuario)->subject)->toBe(TipoAviso::from($tipo)->etiqueta().' · '.$this->convocatoria->codigo);
    }
});

test('el botón lleva a una ruta absoluta con sesión de postulante y sin tokens ni el correo', function () {
    foreach (avisosDeLaPrueba() as $tipo => [$aviso, $destino]) {
        $url = (string) $aviso->toMail($this->usuario)->actionUrl;

        expect($url, $tipo)->toBe($destino)
            ->toStartWith(config('app.url'))
            ->not->toContain('token')
            ->not->toContain('signature')
            ->not->toContain('rosa.quispe.reservado');
    }

    foreach (['postulante.postulaciones.index', 'postulacion.resultados.show'] as $nombre) {
        expect(Route::getRoutes()->getByName($nombre)->gatherMiddleware(), $nombre)->toContain('auth')->toContain('rol:postulante');
    }
});
