<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Jobs\AvisarConvocatoriaConcluida;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Notifications\ConvocatoriaConcluida;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T596: ConvocatoriaConcluida, el job AvisarConvocatoriaConcluida y su
// despacho en ConcluirConvocatoria y DeclararDesierta. Avisa a cada postulación enviada con el
// estado final, nunca a las retiradas (FR-005).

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
 * Cuenta del postulante de la postulación, leída sin aislamiento.
 */
function cuentaDeLaPostulacion(Postulacion $postulacion): User
{
    return consultarSinAislamiento(fn (): User => $postulacion->postulante()->firstOrFail()->user()->firstOrFail());
}

/**
 * Asunto y líneas del único aviso de convocatoria concluida que recibió la cuenta.
 */
function textoDelAvisoDeConclusion(User $usuario): string
{
    $correo = Notification::sent($usuario, ConvocatoriaConcluida::class)->sole()->toMail($usuario);

    return implode("\n", [$correo->subject, ...$correo->introLines, ...$correo->outroLines]);
}

/**
 * Pide una acción de cierre de la convocatoria como RRHH (`conclusion.store` o `desierta.store`).
 *
 * @param  array<string, mixed>  $datos
 */
function cerrarLaConvocatoriaComo(string $ruta, array $datos = []): void
{
    $test = test();
    $url = rutaDeEvaluacion($ruta, $test->convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    $test->actingAs($test->rrhh)->post($url, ['version' => convocatoriaFresca($test->convocatoria)->version, ...$datos])->assertSessionHasNoErrors();
}

test('concluir avisa una vez a cada postulación enviada con «Finalizada»; las retiradas no reciben', function () {
    abrirLosFinales($this->convocatoria);
    $ganadora = postulacionEnviadaEn($this->puesto);
    $otra = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($ganadora, 4500);
    evaluarConEntrevista($otra, 3500);
    vencerElPlazoDe(publicarLosFinales($this->convocatoria, $this->rrhh));
    $retirada = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de($this->puesto)->retirada()->create(['postulante_id' => crearPostulante()->id]));

    cerrarLaConvocatoriaComo('conclusion.store');

    foreach ([$ganadora, $otra] as $postulacion) {
        $cuenta = cuentaDeLaPostulacion($postulacion);

        Notification::assertSentToTimes($cuenta, ConvocatoriaConcluida::class, 1);
        Notification::assertSentTo($cuenta, ConvocatoriaConcluida::class, fn (ConvocatoriaConcluida $aviso): bool => $aviso->convocatoriaId === $this->convocatoria->id
            && $aviso->postulacionId === $postulacion->id
            && $aviso->tenantId === $this->municipalidad->id);
        expect(textoDelAvisoDeConclusion($cuenta))->toContain("Convocatoria concluida · {$this->convocatoria->codigo}")->toContain('Finalizada');
    }

    Notification::assertNotSentTo(cuentaDeLaPostulacion($retirada), ConvocatoriaConcluida::class);
    Notification::assertSentTimes(ConvocatoriaConcluida::class, 2);
});

test('declarar desierta sin aptas avisa a cada postulación enviada con «Desierta»', function () {
    $primera = postulacionEnviadaEn($this->puesto);
    $segunda = postulacionEnviadaEn($this->puesto);
    evaluarPostulacionComo($primera, 'noApta');
    evaluarPostulacionComo($segunda, 'noApta');
    generarActaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();
    vencerElPlazoDe(publicarCurricular($this->convocatoria, $this->rrhh, ultimaActaDe($this->convocatoria)));

    cerrarLaConvocatoriaComo('desierta.store', ['motivo' => 'Ninguna postulación cumplió el perfil.']);

    foreach ([$primera, $segunda] as $postulacion) {
        $cuenta = cuentaDeLaPostulacion($postulacion);

        Notification::assertSentToTimes($cuenta, ConvocatoriaConcluida::class, 1);
        expect(textoDelAvisoDeConclusion($cuenta))->toContain('Desierta')
            ->not->toContain('Ninguna postulación cumplió el perfil');
    }
});

test('declarar desierta sin postulaciones enviadas no avisa a nadie', function () {
    cerrarLaConvocatoriaComo('desierta.store', ['motivo' => 'Nadie postuló al puesto.']);

    Notification::assertSentTimes(ConvocatoriaConcluida::class, 0);
});

test('correr dos veces el reparto deja un solo aviso por postulación', function () {
    $primera = postulacionEnviadaEn($this->puesto);
    evaluarPostulacionComo($primera, 'noApta');
    generarActaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();
    vencerElPlazoDe(publicarCurricular($this->convocatoria, $this->rrhh, ultimaActaDe($this->convocatoria)));
    cerrarLaConvocatoriaComo('desierta.store', ['motivo' => 'Ninguna postulación cumplió el perfil.']);

    AvisarConvocatoriaConcluida::dispatchSync($this->municipalidad->id, $this->convocatoria->id);

    Notification::assertSentToTimes(cuentaDeLaPostulacion($primera), ConvocatoriaConcluida::class, 1);
});
