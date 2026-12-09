<?php

use App\Actions\Evaluacion\DeclararDesierta;
use App\Actions\Reclamos\ResolverReclamo;
use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoReclamo;
use App\Enums\Rol;
use App\Enums\TipoAviso;
use App\Jobs\AvisarConvocatoriaConcluida;
use App\Models\AvisoEnviado;
use App\Models\Municipalidad;
use App\Models\Reclamo;
use App\Notifications\ReclamoResuelto;
use App\Services\MunicipalidadActual;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

// Rojo esperado hasta T596: los avisos y sus despachos. La acción de negocio no depende del envío:
// solo encola y responde igual; una acción revertida no avisa; un envío que falla se reintenta en
// la cola sin tocar la acción y deja la fila reclamada sin `enviado_en` (FR-008, FR-009, SC-003).
// Con la cola `sync` el envío ocurriría dentro de la misma petición, así que la acción y el
// envío se prueban por separado.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
});

/**
 * Curricular publicada con un reclamo presentado por la postulación no apta; devuelve el reclamo.
 */
function reclamoPresentadoParaFalla(): Reclamo
{
    $test = test();
    [$acta, , $noApto] = dosEvaluadasConActa($test->convocatoria, $test->rrhh);
    $publicacion = publicarCurricular($test->convocatoria, $test->rrhh, $acta);
    abrirElPlazoDeReclamos($publicacion);
    presentarReclamoComo($noApto, $test->convocatoria, $publicacion)->assertSessionHasNoErrors();

    return reclamoDe($publicacion, $noApto);
}

/**
 * Curricular publicada y vencida con una sola postulación no apta: lista para declarar desierta.
 */
function listaParaDeclararDesierta(): void
{
    $test = test();
    evaluarPostulacionComo(postulacionEnviadaEn($test->puesto), 'noApta');
    generarActaComo($test->rrhh, $test->convocatoria)->assertSessionHasNoErrors();
    vencerElPlazoDe(publicarCurricular($test->convocatoria, $test->rrhh, ultimaActaDe($test->convocatoria)));
}

/**
 * Filas de `avisos_enviados`, leídas sin aislamiento.
 *
 * @return list<AvisoEnviado>
 */
function filasDeAvisos(): array
{
    return consultarSinAislamiento(fn (): array => AvisoEnviado::query()->orderBy('id')->get()->all());
}

test('resolver un reclamo responde con su redirección normal y solo encola el aviso, sin enviar nada en la petición', function () {
    $reclamo = reclamoPresentadoParaFalla();
    $filasAntes = count(filasDeAvisos());
    Queue::fake();

    resolverReclamoComo($this->vocal, $this->convocatoria, $reclamo)->assertSessionHasNoErrors()->assertRedirect();

    expect(consultarSinAislamiento(fn (): EstadoReclamo => Reclamo::query()->findOrFail($reclamo->id)->estado))->toBe(EstadoReclamo::Fundado)
        ->and(filasDeAvisos())->toHaveCount($filasAntes);
    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $trabajo): bool => $trabajo->notification instanceof ReclamoResuelto);
    Queue::assertCount(1);
});

test('concluir responde con su redirección normal y solo encola el reparto de avisos', function () {
    abrirLosFinales($this->convocatoria);
    evaluarConEntrevista(postulacionEnviadaEn($this->puesto), 4500);
    vencerElPlazoDe(publicarLosFinales($this->convocatoria, $this->rrhh));
    $filasAntes = count(filasDeAvisos());
    Queue::fake();
    $url = rutaDeEvaluacion('conclusion.store', $this->convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    $this->actingAs($this->rrhh)->post($url, ['version' => convocatoriaFresca($this->convocatoria)->version])->assertSessionHasNoErrors()->assertRedirect();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::Finalizada)
        ->and(filasDeAvisos())->toHaveCount($filasAntes);
    Queue::assertPushed(AvisarConvocatoriaConcluida::class, fn (AvisarConvocatoriaConcluida $trabajo): bool => $trabajo->tenantId === $this->municipalidad->id && $trabajo->convocatoriaId === $this->convocatoria->id);
    Queue::assertCount(1);
});

test('una acción dentro de una transacción que se revierte no avisa', function () {
    listaParaDeclararDesierta();
    $version = convocatoriaFresca($this->convocatoria)->version;
    Notification::fake();
    app(MunicipalidadActual::class)->establecer($this->municipalidad);

    try {
        DB::transaction(function () use ($version): void {
            app(DeclararDesierta::class)->ejecutar($this->convocatoria, 'Ninguna postulación cumplió el perfil.', $version, $this->rrhh);

            throw new RuntimeException('Se revierte la transacción.');
        });
    } catch (RuntimeException) {
        // La reversión es lo que se prueba.
    }

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion);
    Notification::assertNothingSent();
});

test('un aviso directo dentro de una transacción que se revierte no se envía ni reclama su fila', function () {
    // Camino real, sin fakes: QueueFake registra el job al instante y no respeta el commit.
    $reclamo = reclamoPresentadoParaFalla();
    $correosAntes = count(iterator_to_array(Mail::mailer('array')->getSymfonyTransport()->messages()));
    $filasAntes = count(filasDeAvisos());
    app(MunicipalidadActual::class)->establecer($this->municipalidad);

    try {
        DB::transaction(function () use ($reclamo): void {
            app(ResolverReclamo::class)->ejecutar($reclamo, EstadoReclamo::Fundado, 'Se corrige la marca.', $this->vocal);

            throw new RuntimeException('Se revierte la transacción.');
        });
    } catch (RuntimeException) {
        // La reversión es lo que se prueba.
    }

    expect(consultarSinAislamiento(fn (): EstadoReclamo => Reclamo::query()->findOrFail($reclamo->id)->estado))->toBe(EstadoReclamo::Presentado)
        ->and(iterator_to_array(Mail::mailer('array')->getSymfonyTransport()->messages()))->toHaveCount($correosAntes)
        ->and(filasDeAvisos())->toHaveCount($filasAntes);
});

test('si el transporte de correo falla, el job del aviso lanza la excepción y deja la acción intacta y la fila sin enviado_en', function () {
    $reclamo = reclamoPresentadoParaFalla();
    Queue::fake();
    resolverReclamoComo($this->vocal, $this->convocatoria, $reclamo)->assertSessionHasNoErrors();
    $trabajo = Queue::pushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $trabajo): bool => $trabajo->notification instanceof ReclamoResuelto)->sole();
    $resuelto = consultarSinAislamiento(fn (): Reclamo => Reclamo::query()->findOrFail($reclamo->id));

    // Transporte que simula a Resend caído.
    Mail::extend('falla', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Resend no respondió.');
        }

        public function __toString(): string
        {
            return 'falla://';
        }
    });
    config(['mail.mailers.falla' => ['transport' => 'falla'], 'mail.default' => 'falla']);
    app(MunicipalidadActual::class)->limpiar();
    $cola = (new SyncQueue)->setConnectionName('sync');
    $cola->setContainer(app());

    expect(fn () => $cola->push($trabajo))->toThrow(TransportException::class, 'Resend no respondió.');

    $despues = consultarSinAislamiento(fn (): Reclamo => Reclamo::query()->findOrFail($reclamo->id));
    $filas = array_values(array_filter(filasDeAvisos(), fn (AvisoEnviado $fila): bool => $fila->tipo === TipoAviso::ReclamoResuelto && $fila->referencia === $reclamo->id));

    expect($despues->estado)->toBe(EstadoReclamo::Fundado)
        ->and($despues->respuesta)->toBe($resuelto->respuesta)
        ->and($despues->resuelto_en->equalTo($resuelto->resuelto_en))->toBeTrue()
        ->and($filas)->toHaveCount(1)
        ->and($filas[0]->enviado_en)->toBeNull();
});
