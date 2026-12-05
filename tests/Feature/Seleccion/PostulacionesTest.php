<?php

use App\Enums\CargoComite;
use App\Enums\EstadoMunicipalidad;
use App\Enums\TipoBonificacion;
use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Sustento;
use App\Models\User;
use App\Models\VersionPostulacion;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T431: PostulacionPolicy (T430), routes/seleccion.php y los controladores
// de selección (FR-029 a FR-031, FR-033, FR-035, SC-006, R-90). El plazo se fija respecto de
// `SELECT CURRENT_TIMESTAMP(6)`, nunca con travelTo().

beforeEach(function () {
    Storage::fake('archivos');
    Storage::disk('archivos')->buildTemporaryUrlsUsing(
        fn (string $ruta, DateTimeInterface $vence, array $opciones): string => 'https://r2.test/'.$ruta.'?'.http_build_query($opciones),
    );

    $this->municipalidad = Municipalidad::factory()->create();
    $this->rrhh = rrhhDeConvocatorias($this->municipalidad);
    $this->convocatoria = convocatoriaAbierta($this->municipalidad, cargos: ['Asistente administrativo', 'Chofer']);
    $this->postulante = crearPostulante(datos: ['dni' => '45678912', 'nombres' => 'María Quispe Huamán']);
    $this->postulacion = enviadaEn($this->convocatoria, $this->postulante);
});

/**
 * Envía de verdad (R-84) la postulación del postulante al puesto de ese orden.
 */
function enviadaEn(Convocatoria $convocatoria, Postulante $postulante, int $orden = 0): Postulacion
{
    $borrador = borradorCompletoDe($postulante, puestoDe($convocatoria, $orden));
    enviarPostulacion($postulante, $convocatoria, $borrador->revision)->assertSessionHasNoErrors();

    return postulacionDe($postulante, $convocatoria);
}

/**
 * Vence el plazo con la hora de la BD sin tocar el estado guardado (`en_postulacion`).
 */
function cerrarPlazo(Convocatoria $convocatoria): void
{
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));
}

function evaluadorDe(Municipalidad $municipalidad): User
{
    return crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
}

function miembroDelComite(Convocatoria $convocatoria, CargoComite $cargo = CargoComite::Presidente, bool $reemplazado = false): User
{
    $evaluador = evaluadorDe($convocatoria->municipalidad()->firstOrFail());

    enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create([
        'user_id' => $evaluador->id,
        'cargo' => $cargo,
        'reemplazado_en' => $reemplazado ? horaDeLaBd() : null,
    ]));

    return $evaluador;
}

/**
 * @param  array<string, mixed>  $parametros
 */
function verSeleccion(User $usuario, string $ruta, Municipalidad $municipalidad, array $parametros = []): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->get(route("seleccion.{$ruta}", [$municipalidad->slug, ...$parametros]));
}

function verLista(User $usuario, Convocatoria $convocatoria, array $filtros = []): TestResponse
{
    return verSeleccion($usuario, 'postulaciones.index', convocatoriaFresca($convocatoria)->municipalidad()->firstOrFail(), [$convocatoria->id, ...$filtros]);
}

function verExpediente(User $usuario, Convocatoria $convocatoria, Postulacion $postulacion): TestResponse
{
    return verSeleccion($usuario, 'postulaciones.show', convocatoriaFresca($convocatoria)->municipalidad()->firstOrFail(), [$convocatoria->id, $postulacion->id]);
}

function verSustento(User $usuario, Convocatoria $convocatoria, Postulacion $postulacion, Sustento $sustento): TestResponse
{
    return verSeleccion($usuario, 'sustentos.show', convocatoriaFresca($convocatoria)->municipalidad()->firstOrFail(), [$convocatoria->id, $postulacion->id, $sustento->id]);
}

function sustentoDeLaVersion(Postulacion $postulacion): Sustento
{
    return consultarSinAislamiento(fn (): Sustento => $postulacion->versionVigente()->firstOrFail()->sustentos()->firstOrFail());
}

test('antes del cierre RRHH solo ve el conteo por puesto, el total y las retiradas', function () {
    enviadaEn($this->convocatoria, crearPostulante(datos: ['nombres' => 'Juan Rojas Díaz']), 1);
    enContextoGlobal(fn () => Postulacion::factory()->de(puestoDe($this->convocatoria))->retirada()->create(['postulante_id' => crearPostulante()->id]));
    enContextoGlobal(fn () => Postulacion::factory()->de(puestoDe($this->convocatoria))->borrador()->create(['postulante_id' => crearPostulante()->id]));

    $props = propsDeInertia(verLista($this->rrhh, $this->convocatoria));

    expect($props['cerrada'])->toBeFalse()
        ->and($props['postulaciones'])->toBeNull()
        ->and($props['conteo']['total'])->toBe(2)
        ->and($props['conteo']['retiradas'])->toBe(1)
        ->and(array_column($props['conteo']['puestos'], 'enviadas', 'cargo'))->toBe(['Asistente administrativo' => 1, 'Chofer' => 1])
        ->and(json_encode($props, JSON_UNESCAPED_UNICODE))->not->toContain('45678912')->not->toContain('Quispe')->not->toContain('Rojas')
        ->not->toContain($this->postulacion->codigoVisible());
});

test('antes del cierre nadie abre un expediente ni un sustento', function () {
    $sustento = sustentoDeLaVersion($this->postulacion);

    verExpediente($this->rrhh, $this->convocatoria, $this->postulacion)->assertForbidden();
    verSustento($this->rrhh, $this->convocatoria, $this->postulacion, $sustento)->assertForbidden();

    expect(auditoriasDe('expediente.abierto'))->toBe([])
        ->and(auditoriasDe('sustento.abierto'))->toBe([]);
});

test('antes del cierre el evaluador del comité no ve la lista ni el expediente', function () {
    $evaluador = miembroDelComite($this->convocatoria);

    verLista($evaluador, $this->convocatoria)->assertForbidden();
    verExpediente($evaluador, $this->convocatoria, $this->postulacion)->assertForbidden();
});

test('el inicio de selección lista las convocatorias con su conteo, y al evaluador solo las de sus comités vigentes', function () {
    $otra = convocatoriaAbierta($this->municipalidad);
    $evaluador = miembroDelComite($this->convocatoria);
    $reemplazado = miembroDelComite($otra, reemplazado: true);

    $deRrhh = propsDeInertia(verSeleccion($this->rrhh, 'index', $this->municipalidad))['convocatorias'];
    $antes = propsDeInertia(verSeleccion($evaluador, 'index', $this->municipalidad))['convocatorias'];

    expect(array_column($deRrhh, 'postulaciones_enviadas', 'id'))->toEqual([$this->convocatoria->id => 1, $otra->id => 0])
        ->and(array_column($antes, 'id'))->toBe([$this->convocatoria->id])
        ->and($antes[0]['postulaciones_enviadas'])->toBeNull()
        ->and(propsDeInertia(verSeleccion($reemplazado, 'index', $this->municipalidad))['convocatorias'])->toBe([]);

    cerrarPlazo($this->convocatoria);
    $despues = propsDeInertia(verSeleccion($evaluador, 'index', $this->municipalidad))['convocatorias'];

    expect($despues[0]['postulaciones_enviadas'])->toBe(1)
        ->and($despues[0]['estado_efectivo'])->toBe('cerrada');
});

test('después del cierre la lista muestra a cada postulante enviado, aunque el estado guardado siga en postulación', function () {
    cerrarPlazo($this->convocatoria);
    $version = versionesDe($this->postulacion)[0];

    $props = propsDeInertia(verLista($this->rrhh, $this->convocatoria));
    $filas = $props['postulaciones']['data'];

    expect(convocatoriaFresca($this->convocatoria)->estado->value)->toBe('en_postulacion')
        ->and($props['cerrada'])->toBeTrue()
        ->and($filas)->toHaveCount(1)
        ->and($filas[0]['id'])->toBe($this->postulacion->id)
        ->and($filas[0]['codigo'])->toBe($this->postulacion->codigoVisible())
        ->and($filas[0]['dni'])->toBe('45678912')
        ->and($filas[0]['nombres'])->toBe('María Quispe Huamán')
        ->and($filas[0]['puesto'])->toBe('Asistente administrativo')
        // UTC ISO 8601: la interfaz lo muestra en hora de Lima.
        ->and($filas[0]['ultimo_envio_en'])->toBe($version->enviada_en->utc()->format('Y-m-d\TH:i:s.u\Z'))
        ->and($filas[0]['numero'])->toBe(1)
        ->and($filas[0]['bonificaciones'])->toBe([])
        ->and($filas[0]['sustentos'])->toBe(['total' => 1, 'verificados' => 1, 'en_verificacion' => 0, 'rechazados' => 0]);
});

test('la fila muestra las bonificaciones declaradas en la versión vigente', function () {
    enContextoGlobal(function (): void {
        $postulacion = Postulacion::factory()->de(puestoDe($this->convocatoria, 1))->create([
            'postulante_id' => crearPostulante()->id,
            'estado' => 'enviada',
            'revision' => 1,
            'revision_enviada' => 1,
            'ultima_version' => 1,
        ]);
        $version = VersionPostulacion::factory()->de($postulacion)->create(['bonificacion_discapacidad' => true, 'bonificacion_ffaa' => true]);
        $postulacion->forceFill(['version_vigente_id' => $version->id, 'puesto_vigente_id' => $version->puesto_id])->save();
    });
    cerrarPlazo($this->convocatoria);

    $filas = propsDeInertia(verLista($this->rrhh, $this->convocatoria, ['puesto' => puestoDe($this->convocatoria, 1)->id]))['postulaciones']['data'];

    expect($filas)->toHaveCount(1)
        ->and($filas[0]['bonificaciones'])->toBe([TipoBonificacion::Discapacidad->value, TipoBonificacion::Ffaa->value]);
});

test('filtra por puesto y busca por DNI o nombre sin distinguir mayúsculas ni tildes', function () {
    $juan = enviadaEn($this->convocatoria, crearPostulante(datos: ['dni' => '70000001', 'nombres' => 'Juan Rojas Díaz']), 1);
    cerrarPlazo($this->convocatoria);

    $ids = fn (array $filtros): array => array_column(propsDeInertia(verLista($this->rrhh, $this->convocatoria, $filtros))['postulaciones']['data'], 'id');

    expect($ids([]))->toBe([$this->postulacion->id, $juan->id])
        ->and($ids(['puesto' => puestoDe($this->convocatoria, 1)->id]))->toBe([$juan->id])
        ->and($ids(['buscar' => '4567']))->toBe([$this->postulacion->id])
        ->and($ids(['buscar' => 'quispe huaman']))->toBe([$this->postulacion->id])
        ->and($ids(['buscar' => 'DIAZ']))->toBe([$juan->id])
        ->and($ids(['buscar' => 'zzz']))->toBe([]);

    verLista($this->rrhh, $this->convocatoria, ['puesto' => puestoDe(convocatoriaAbierta($this->municipalidad))->id])->assertNotFound();
});

test('la lista pagina de 25 en 25', function () {
    enContextoGlobal(function (): void {
        $puesto = puestoDe($this->convocatoria);

        for ($i = 0; $i < 25; $i++) {
            Postulacion::factory()->de($puesto)->enviada()->create(['postulante_id' => crearPostulante()->id]);
        }
    });
    cerrarPlazo($this->convocatoria);

    expect(propsDeInertia(verLista($this->rrhh, $this->convocatoria))['postulaciones']['data'])->toHaveCount(25)
        ->and(propsDeInertia(verLista($this->rrhh, $this->convocatoria, ['page' => 2]))['postulaciones']['data'])->toHaveCount(1);
});

test('las retiradas no aparecen: solo se informa su número y su expediente da 404', function () {
    $retirada = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de(puestoDe($this->convocatoria))->retirada()->create(['postulante_id' => crearPostulante()->id]));
    cerrarPlazo($this->convocatoria);

    $props = propsDeInertia(verLista($this->rrhh, $this->convocatoria));

    expect(array_column($props['postulaciones']['data'], 'id'))->toBe([$this->postulacion->id])
        ->and($props['conteo']['retiradas'])->toBe(1);

    verExpediente($this->rrhh, $this->convocatoria, $retirada)->assertNotFound();
});

test('un miembro vigente del comité entra; uno reemplazado o ajeno recibe 403', function () {
    $vigente = miembroDelComite($this->convocatoria);
    $reemplazado = miembroDelComite($this->convocatoria, CargoComite::Secretario, reemplazado: true);
    $ajeno = evaluadorDe($this->municipalidad);
    miembroDelComite(convocatoriaAbierta($this->municipalidad));
    cerrarPlazo($this->convocatoria);
    $sustento = sustentoDeLaVersion($this->postulacion);

    verLista($vigente, $this->convocatoria)->assertOk();
    verExpediente($vigente, $this->convocatoria, $this->postulacion)->assertOk();
    verSustento($vigente, $this->convocatoria, $this->postulacion, $sustento)->assertRedirect();

    foreach ([$reemplazado, $ajeno] as $usuario) {
        verLista($usuario, $this->convocatoria)->assertForbidden();
        verExpediente($usuario, $this->convocatoria, $this->postulacion)->assertForbidden();
        verSustento($usuario, $this->convocatoria, $this->postulacion, $sustento)->assertForbidden();
    }
});

test('otra municipalidad recibe 404 y el Súper Admin 403', function () {
    cerrarPlazo($this->convocatoria);
    $sustento = sustentoDeLaVersion($this->postulacion);
    $otra = Municipalidad::factory()->create();
    $ajeno = rrhhDeConvocatorias($otra);
    $superAdmin = superAdminConDobleFactor();

    // Con la dirección de la municipalidad dueña.
    verSeleccion($ajeno, 'index', $this->municipalidad)->assertNotFound();
    verLista($ajeno, $this->convocatoria)->assertNotFound();
    verExpediente($ajeno, $this->convocatoria, $this->postulacion)->assertNotFound();
    verSustento($ajeno, $this->convocatoria, $this->postulacion, $sustento)->assertNotFound();

    // Con su propia dirección y los IDs ajenos.
    verSeleccion($ajeno, 'postulaciones.index', $otra, [$this->convocatoria->id])->assertNotFound();
    verSeleccion($ajeno, 'postulaciones.show', $otra, [$this->convocatoria->id, $this->postulacion->id])->assertNotFound();
    verSeleccion($ajeno, 'sustentos.show', $otra, [$this->convocatoria->id, $this->postulacion->id, $sustento->id])->assertNotFound();

    verLista($superAdmin, $this->convocatoria)->assertForbidden();
    verExpediente($superAdmin, $this->convocatoria, $this->postulacion)->assertForbidden();
});

test('el expediente muestra la versión vigente en solo lectura y audita la apertura sin datos personales', function () {
    cerrarPlazo($this->convocatoria);
    // Cambios del borrador que nunca se enviaron.
    enContextoGlobal(function (): void {
        $actual = Postulacion::query()->findOrFail($this->postulacion->id);
        $borrador = $actual->borrador;
        $borrador['respuestas'][array_key_first($borrador['respuestas'])]['declaracion'] = 'Texto que no se envió.';
        $actual->forceFill(['borrador' => $borrador, 'revision' => $actual->revision + 1])->save();
    });
    $version = versionesDe($this->postulacion)[0];

    $props = propsDeInertia(verExpediente($this->rrhh, $this->convocatoria, $this->postulacion));
    $expediente = $props['expediente'];

    expect($props['postulacion'])->toBe(['id' => $this->postulacion->id, 'codigo' => $this->postulacion->codigoVisible()])
        ->and($expediente['numero'])->toBe(1)
        ->and($expediente['huella'])->toBe($version->huella_expediente)
        ->and($expediente['sello'])->toBe($version->sello)
        ->and($expediente['identidad']['nombres'])->toBe('María Quispe Huamán')
        ->and($expediente['requisitos'][0]['declaracion'])->toBe('Cumplo este requisito.')
        ->and($expediente['requisitos'][0]['sustentos'])->toHaveCount(1)
        ->and($expediente['bonificaciones'])->toBe([])
        ->and($expediente['aceptaciones'])->not->toBeEmpty()
        ->and($expediente['aceptaciones'][0]['version'])->toBeString()
        ->and($expediente['aceptaciones'][0]['sha256'])->toHaveLength(64)
        ->and(json_encode($expediente))->not->toContain('Texto que no se');

    $auditorias = auditoriasDe('expediente.abierto');

    expect($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->tenant_id)->toBe($this->municipalidad->id)
        ->and($auditorias[0]->actor_id)->toBe($this->rrhh->id)
        ->and($auditorias[0]->sujeto_id)->toBe($this->postulacion->id)
        ->and($auditorias[0]->detalle)->toBe(['codigo' => $this->postulacion->codigo]);
});

test('una postulación de otra convocatoria o un sustento de otra postulación dan 404', function () {
    $abierta = convocatoriaAbierta($this->municipalidad);
    $deLaAbierta = enviadaEn($abierta, crearPostulante());
    $otra = enviadaEn($this->convocatoria, crearPostulante());
    cerrarPlazo($this->convocatoria);

    verExpediente($this->rrhh, $this->convocatoria, $deLaAbierta)->assertNotFound();
    verSustento($this->rrhh, $this->convocatoria, $deLaAbierta, sustentoDeLaVersion($deLaAbierta))->assertNotFound();
    verSustento($this->rrhh, $this->convocatoria, $this->postulacion, sustentoDeLaVersion($otra))->assertNotFound();
});

test('el sustento de la versión vigente redirige a una URL temporal inline y queda auditado', function () {
    cerrarPlazo($this->convocatoria);
    $sustento = sustentoDeLaVersion($this->postulacion);

    $destino = (string) verSustento($this->rrhh, $this->convocatoria, $this->postulacion, $sustento)->assertRedirect()->headers->get('Location');

    expect($destino)->toStartWith('https://r2.test/'.$sustento->clave)
        ->and(urldecode($destino))->toContain('inline; filename=');

    $auditorias = auditoriasDe('sustento.abierto');

    expect($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->sujeto_id)->toBe($this->postulacion->id)
        ->and($auditorias[0]->detalle)->toBe(['codigo' => $this->postulacion->codigo, 'sustento_id' => $sustento->id]);
});

test('un sustento fuera de la versión vigente o sin archivo da 404', function () {
    $sinEnviar = enContextoGlobal(function (): Sustento {
        $requisito = $this->postulacion->puesto->requisitos()->firstOrFail();

        return Sustento::factory()->de($this->postulacion)->paraRequisito($requisito)->verificado()->create();
    });
    cerrarPlazo($this->convocatoria);

    verSustento($this->rrhh, $this->convocatoria, $this->postulacion, $sinEnviar)->assertNotFound();

    $rechazado = sustentoDeLaVersion($this->postulacion);
    enContextoGlobal(fn () => Sustento::query()->findOrFail($rechazado->id)->forceFill(['estado' => 'rechazado', 'motivo_rechazo' => 'El PDF tiene contraseña.'])->save());

    verSustento($this->rrhh, $this->convocatoria, $this->postulacion, $rechazado)->assertNotFound();

    expect(auditoriasDe('sustento.abierto'))->toBe([]);
});

test('con la municipalidad suspendida la selección sigue disponible', function () {
    cerrarPlazo($this->convocatoria);
    $this->municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida, 'suspendida_en' => horaDeLaBd()])->save();

    verLista($this->rrhh, $this->convocatoria)->assertOk();
    verExpediente($this->rrhh, $this->convocatoria, $this->postulacion)->assertOk();
});

test('toda respuesta de selección va sin caché y lee del Primary', function () {
    cerrarPlazo($this->convocatoria);

    $respuestas = [
        verSeleccion($this->rrhh, 'index', $this->municipalidad),
        verLista($this->rrhh, $this->convocatoria),
        verExpediente($this->rrhh, $this->convocatoria, $this->postulacion),
        verSustento($this->rrhh, $this->convocatoria, $this->postulacion, sustentoDeLaVersion($this->postulacion)),
    ];

    foreach ($respuestas as $respuesta) {
        expect((string) $respuesta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    }

    $rutas = collect(Route::getRoutes()->getRoutes())->filter(fn ($ruta): bool => str_starts_with((string) $ruta->getName(), 'seleccion.'));

    expect($rutas)->not->toBeEmpty();

    foreach ($rutas as $ruta) {
        expect($ruta->gatherMiddleware())->toContain('rol:rrhh,evaluador', 'sin.cache', 'leer.primary');
    }
});
