<?php

use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Sustento;
use App\Models\VersionPostulacion;
use App\Services\AlmacenDeDocumentos;
use Carbon\CarbonImmutable;
use Database\Factories\SustentoFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

// T437: municas:limpiar-sustentos y sus cuatro reglas (FR-017, R-87). Los plazos se fijan
// respecto de la hora de la BD, nunca con travelTo() (Principio II).

beforeEach(function () {
    Storage::fake('archivos');
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaAbierta($this->municipalidad);
});

function postulacionPara(Convocatoria $convocatoria, string $estado = 'borrador'): Postulacion
{
    $postulante = crearPostulante();

    return enContextoGlobal(fn (): Postulacion => Postulacion::factory()
        ->de(puestoDe($convocatoria))
        ->{$estado}()
        ->create(['postulante_id' => $postulante->id])
        ->refresh());
}

/**
 * Sustento de la postulación con su objeto en el disco.
 *
 * @param  Closure(SustentoFactory): SustentoFactory|null  $estado
 * @param  array<string, mixed>  $atributos
 */
function sustentoDe(Postulacion $postulacion, ?Closure $estado = null, array $atributos = []): Sustento
{
    return enContextoGlobal(function () use ($postulacion, $estado, $atributos): Sustento {
        $factory = Sustento::factory()->de($postulacion)->verificado();
        $sustento = ($estado === null ? $factory : $estado($factory))->create($atributos);
        Storage::disk('archivos')->put($sustento->clave, SustentoFactory::CONTENIDO);

        return $sustento;
    });
}

/**
 * Segunda versión enviada, que pasa a ser la vigente.
 */
function reenviar(Postulacion $postulacion): VersionPostulacion
{
    return enContextoGlobal(function () use ($postulacion): VersionPostulacion {
        $version = VersionPostulacion::factory()->de($postulacion)->create(['numero' => 2, 'revision' => 2]);
        $postulacion->forceFill(['revision' => 2, 'revision_enviada' => 2, 'ultima_version' => 2, 'version_vigente_id' => $version->id])->save();

        return $version;
    });
}

function enVersiones(Sustento $sustento, VersionPostulacion ...$versiones): void
{
    enContextoGlobal(fn () => $sustento->versiones()->attach(array_map(fn (VersionPostulacion $version): int => $version->id, $versiones)));
}

function cerradaHace(Convocatoria $convocatoria, CarbonImmutable $cierre): void
{
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update([
        'postulacion_inicio_en' => $cierre->subDay(),
        'postulacion_cierre_en' => $cierre,
    ]));
}

function sustentoTrasLimpiar(Sustento $sustento): Sustento
{
    return consultarSinAislamiento(fn (): Sustento => Sustento::query()->findOrFail($sustento->id));
}

/**
 * Borrado: sin objeto y con `borrado_en`. Conservado: con ambos como estaban.
 */
function fueBorrado(Sustento $sustento): bool
{
    $fresco = sustentoTrasLimpiar($sustento);
    $hayObjeto = Storage::disk('archivos')->exists($fresco->clave);

    expect($hayObjeto)->toBe($fresco->borrado_en === null);

    return $fresco->borrado_en !== null;
}

function limpiarSustentos(): void
{
    expect(Artisan::call('municas:limpiar-sustentos'))->toBe(0);
}

test('con el plazo abierto, borra los pendientes de más de 24 h y conserva lo demás del borrador', function () {
    $postulacion = postulacionPara($this->convocatoria);
    $ahora = horaDeLaBd();
    $viejo = sustentoDe($postulacion, fn ($f) => $f->pendiente(), ['created_at' => $ahora->subHours(25)]);
    $reciente = sustentoDe($postulacion, fn ($f) => $f->pendiente(), ['created_at' => $ahora->subHours(23)]);
    $verificado = sustentoDe($postulacion, atributos: ['created_at' => $ahora->subHours(48)]);
    $subido = sustentoDe($postulacion, fn ($f) => $f->subido(), ['created_at' => $ahora->subHours(48)]);

    limpiarSustentos();

    expect(fueBorrado($viejo))->toBeTrue()
        ->and(fueBorrado($reciente))->toBeFalse()
        ->and(fueBorrado($verificado))->toBeFalse()
        ->and(fueBorrado($subido))->toBeFalse();
});

test('borra a las 24 h los desvinculados que no están en ninguna versión', function () {
    $postulacion = postulacionPara($this->convocatoria, 'enviada');
    $ahora = horaDeLaBd();
    $viejo = sustentoDe($postulacion, atributos: ['desvinculado_en' => $ahora->subHours(25)]);
    $reciente = sustentoDe($postulacion, atributos: ['desvinculado_en' => $ahora->subHours(23)]);
    $deLaVigente = sustentoDe($postulacion, atributos: ['desvinculado_en' => $ahora->subHours(25)]);
    enVersiones($deLaVigente, versionesDe($postulacion)[0]);

    limpiarSustentos();

    expect(fueBorrado($viejo))->toBeTrue()
        ->and(fueBorrado($reciente))->toBeFalse()
        ->and(fueBorrado($deLaVigente))->toBeFalse();
});

test('después del cierre borra lo que nunca se envió y conserva lo de la versión vigente, también si se retiró', function (string $estado) {
    $borrador = sustentoDe(postulacionPara($this->convocatoria), fn ($f) => $f->subido());
    $postulacion = postulacionPara($this->convocatoria, $estado);
    $enviado = sustentoDe($postulacion);
    enVersiones($enviado, versionesDe($postulacion)[0]);
    $agregadoSinReenviar = sustentoDe($postulacion);
    cerradaHace($this->convocatoria, horaDeLaBd()->subDays(30));

    limpiarSustentos();

    expect(fueBorrado($borrador))->toBeTrue()
        ->and(fueBorrado($agregadoSinReenviar))->toBeTrue()
        ->and(fueBorrado($enviado))->toBeFalse();
})->with(['enviada', 'retirada']);

test('lo que nunca se envió se conserva 7 días tras el cierre', function (int $dias, bool $borrado) {
    $sinEnviar = sustentoDe(postulacionPara($this->convocatoria), fn ($f) => $f->subido());
    $postulacion = postulacionPara($this->convocatoria, 'enviada');
    $agregadoSinReenviar = sustentoDe($postulacion);
    cerradaHace($this->convocatoria, horaDeLaBd()->subDays($dias));

    limpiarSustentos();

    expect(fueBorrado($sinEnviar))->toBe($borrado)
        ->and(fueBorrado($agregadoSinReenviar))->toBe($borrado);
})->with(['a la hora del cierre' => [0, false], 'a los 6 días' => [6, false], 'a los 8 días' => [8, true]]);

test('lo que solo está en versiones reemplazadas se borra 7 días después del cierre', function (int $dias, bool $borrado) {
    $postulacion = postulacionPara($this->convocatoria, 'enviada');
    $primera = versionesDe($postulacion)[0];
    $segunda = reenviar($postulacion);
    $reemplazado = sustentoDe($postulacion, atributos: ['desvinculado_en' => horaDeLaBd()->subDays(20)]);
    enVersiones($reemplazado, $primera);
    $conservado = sustentoDe($postulacion);
    enVersiones($conservado, $primera, $segunda);
    cerradaHace($this->convocatoria, horaDeLaBd()->subDays($dias));

    limpiarSustentos();

    expect(fueBorrado($reemplazado))->toBe($borrado)
        ->and(fueBorrado($conservado))->toBeFalse();
})->with(['a los 6 días' => [6, false], 'a los 8 días' => [8, true]]);

test('conserva la fila y su huella, limpia todas las municipalidades y repetirlo no cambia nada', function () {
    $otra = convocatoriaAbierta(Municipalidad::factory()->create());
    $sustentos = [
        sustentoDe(postulacionPara($this->convocatoria)),
        sustentoDe(postulacionPara($otra)),
    ];
    cerradaHace($this->convocatoria, horaDeLaBd()->subDays(8));
    cerradaHace($otra, horaDeLaBd()->subDays(8));
    $foto = fn (): array => array_map(fn (Sustento $sustento): array => [
        sustentoTrasLimpiar($sustento)->borrado_en?->format('Y-m-d H:i:s.u'),
        sustentoTrasLimpiar($sustento)->sha256,
    ], $sustentos);

    limpiarSustentos();
    $primeraCorrida = $foto();
    limpiarSustentos();

    expect(array_map(fueBorrado(...), $sustentos))->toBe([true, true])
        ->and(array_column($primeraCorrida, 1))->toBe(array_fill(0, 2, hash('sha256', SustentoFactory::CONTENIDO)))
        ->and($foto())->toBe($primeraCorrida);
});

test('si un objeto no se puede borrar, su fila queda para la siguiente corrida y las demás se limpian', function () {
    $postulacion = postulacionPara($this->convocatoria);
    $falla = sustentoDe($postulacion);
    $otro = sustentoDe($postulacion);
    cerradaHace($this->convocatoria, horaDeLaBd()->subDays(8));
    $this->partialMock(AlmacenDeDocumentos::class, function ($almacen) use ($falla): void {
        $almacen->shouldReceive('borrar')->andReturnUsing(function (string $clave) use ($falla): void {
            throw_if($clave === $falla->clave, new RuntimeException('R2 no responde.'));
            Storage::disk('archivos')->delete($clave);
        });
    });

    limpiarSustentos();

    expect(fueBorrado($falla))->toBeFalse()
        ->and(fueBorrado($otro))->toBeTrue();
});

test('la limpieza de sustentos está programada todos los días a las 03:45 de Lima', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn ($evento): bool => str_contains((string) $evento->command, 'municas:limpiar-sustentos'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('45 3 * * *')
        ->and($evento->timezone)->toBe('America/Lima')
        ->and($evento->withoutOverlapping)->toBeTrue();
});
