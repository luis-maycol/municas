<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Enums\TipoAviso;
use App\Jobs\AvisarResultadosPublicados;
use App\Models\AvisoEnviado;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Notifications\AvisoAlPostulante;
use App\Notifications\ResultadosPublicados;
use App\Services\RegistroDeAvisos;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as NotificacionDeLaravel;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Rojo esperado hasta T592: AvisoEnviado (T590), RegistroDeAvisos (T591), AvisoAlPostulante y el
// listener MarcarAvisoEnviado (T592); el reparto repetido, hasta T594. Exactamente una vez por
// postulación y hecho: la fila se reclama con el UUID de la notificación antes de enviar y
// `NotificationSent` la marca como enviada (FR-010, FR-011, SC-001, R-119).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->postulacion = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->enviada()->create(['tenant_id' => $this->municipalidad->id]));
});

/**
 * Reclama el aviso «postulación recibida» de la postulación de la prueba con ese UUID.
 */
function reclamarAviso(string $uuid, ?Postulacion $postulacion = null): bool
{
    $postulacion ??= test()->postulacion;

    return enContextoGlobal(fn (): bool => app(RegistroDeAvisos::class)->reclamar($postulacion->tenant_id, $postulacion->id, TipoAviso::PostulacionRecibida, $postulacion->id, $uuid));
}

/**
 * Filas de `avisos_enviados` de la postulación, leídas sin aislamiento.
 *
 * @return list<AvisoEnviado>
 */
function avisosDe(Postulacion $postulacion): array
{
    return consultarSinAislamiento(fn (): array => AvisoEnviado::query()->where('postulacion_id', $postulacion->id)->orderBy('id')->get()->all());
}

/**
 * Aviso mínimo para probar la base sin depender de ninguno de los cuatro concretos.
 */
function avisoDePrueba(Postulacion $postulacion): AvisoAlPostulante
{
    return new class($postulacion->tenant_id, $postulacion->id) extends AvisoAlPostulante
    {
        public function tipo(): TipoAviso
        {
            return TipoAviso::PostulacionRecibida;
        }

        public function referencia(): int
        {
            return $this->postulacionId;
        }

        protected function mensaje(): MailMessage
        {
            return new MailMessage;
        }
    };
}

test('el mismo UUID reclama dos veces mientras no se envíe (reintento del mismo job)', function () {
    $uuid = (string) Str::uuid();

    expect(reclamarAviso($uuid))->toBeTrue()
        ->and(reclamarAviso($uuid))->toBeTrue()
        ->and(avisosDe($this->postulacion))->toHaveCount(1);
});

test('otro UUID para la misma postulación, tipo y referencia no reclama (duplicado)', function () {
    reclamarAviso((string) Str::uuid());

    expect(reclamarAviso((string) Str::uuid()))->toBeFalse()
        ->and(avisosDe($this->postulacion))->toHaveCount(1);
});

test('tras marcarlo enviado ni el mismo UUID vuelve a reclamar', function () {
    $uuid = (string) Str::uuid();
    reclamarAviso($uuid);

    enContextoGlobal(fn () => app(RegistroDeAvisos::class)->marcarEnviado($uuid));

    expect(reclamarAviso($uuid))->toBeFalse()
        ->and(avisosDe($this->postulacion)[0]->enviado_en)->not->toBeNull();
});

test('la BD impone la unicidad: un segundo insert directo de la misma clave viola el UNIQUE', function () {
    reclamarAviso((string) Str::uuid());

    expect(fn () => enContextoGlobal(fn () => AvisoEnviado::factory()->create([
        'tenant_id' => $this->municipalidad->id,
        'postulacion_id' => $this->postulacion->id,
        'tipo' => TipoAviso::PostulacionRecibida,
        'referencia' => $this->postulacion->id,
    ])))->toThrow(QueryException::class);
});

test('NotificationSent de un aviso al postulante marca enviado_en con la hora de la BD; otra notificación no toca nada', function () {
    $aviso = avisoDePrueba($this->postulacion);
    $aviso->id = (string) Str::uuid();
    $usuario = consultarSinAislamiento(fn () => $this->postulacion->postulante()->firstOrFail()->user()->firstOrFail());
    reclamarAviso($aviso->id);

    $otra = new class extends NotificacionDeLaravel {};
    $otra->id = $aviso->id;
    event(new NotificationSent($usuario, $otra, 'mail'));

    expect(avisosDe($this->postulacion)[0]->enviado_en)->toBeNull();

    $antes = horaDeLaBd();
    event(new NotificationSent($usuario, $aviso, 'mail'));
    $despues = horaDeLaBd();
    $enviadoEn = avisosDe($this->postulacion)[0]->enviado_en;

    expect($enviadoEn)->not->toBeNull()
        ->and($enviadoEn->between($antes, $despues))->toBeTrue();
});

test('marcar enviado busca la fila por un índice sobre notificacion_id', function () {
    $indices = array_map(fn (array $indice): array => $indice['columns'], Schema::getIndexes('avisos_enviados'));

    expect($indices)->toContain(['notificacion_id'])
        ->and($indices)->toContain(['postulacion_id', 'tipo', 'referencia']);
});

test('la fila no guarda el correo ni el contenido: solo las columnas del modelo de datos', function () {
    expect(Schema::getColumnListing('avisos_enviados'))->toEqualCanonicalizing([
        'id', 'tenant_id', 'postulacion_id', 'tipo', 'referencia', 'notificacion_id', 'enviado_en', 'created_at',
    ]);

    reclamarAviso((string) Str::uuid());
    $fila = avisosDe($this->postulacion)[0];

    expect($fila->tenant_id)->toBe($this->municipalidad->id)
        ->and($fila->tipo)->toBe(TipoAviso::PostulacionRecibida)
        ->and($fila->referencia)->toBe($this->postulacion->id)
        ->and($fila->created_at)->not->toBeNull();
});

test('correr dos veces el reparto de una publicación deja un solo aviso por postulación', function () {
    Storage::fake('archivos');
    Notification::fake();
    $convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $rrhh = miembroDelPanel($convocatoria, Rol::Rrhh, CargoComite::Presidente);
    [$acta, $apto, $noApto] = dosEvaluadasConActa($convocatoria, $rrhh);
    $publicacion = publicarCurricular($convocatoria, $rrhh, $acta);

    AvisarResultadosPublicados::dispatchSync($this->municipalidad->id, $publicacion->id);
    AvisarResultadosPublicados::dispatchSync($this->municipalidad->id, $publicacion->id);

    Notification::assertSentToTimes($apto->user, ResultadosPublicados::class, 1);
    Notification::assertSentToTimes($noApto->user, ResultadosPublicados::class, 1);

    expect(consultarSinAislamiento(fn (): int => AvisoEnviado::query()->where('tipo', TipoAviso::ResultadosPublicados)->where('referencia', $publicacion->id)->count()))->toBe(2);
});
