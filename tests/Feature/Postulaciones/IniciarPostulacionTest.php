<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoMunicipalidad;
use App\Enums\EstadoPostulacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T397: IniciarPostulacion, AsistenteController@store y la ruta
// postulacion.store (FR-001, FR-004, FR-006, R-83).

beforeEach(function () {
    Storage::fake('archivos');
});

test('un postulante verificado elige un puesto de la convocatoria y queda un borrador con código', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $puesto = puestoDe($convocatoria);
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)
        ->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => $puesto->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'datos']));

    $postulacion = postulacionDe($postulante, $convocatoria);

    expect($postulacion)->not->toBeNull()
        ->and($postulacion->estado)->toBe(EstadoPostulacion::Borrador)
        ->and($postulacion->puesto_id)->toBe($puesto->id)
        ->and($postulacion->tenant_id)->toBe($municipalidad->id)
        ->and($postulacion->revision)->toBe(0)
        ->and($postulacion->codigo)->toMatch('/^[0-9A-HJKMNP-TV-Z]{10}$/');
});

test('una segunda llamada, con otro puesto, devuelve la misma postulación sin cambiar su puesto', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad, cargos: ['Asistente administrativo', 'Chofer']);
    [$primero, $segundo] = [puestoDe($convocatoria), puestoDe($convocatoria, 1)];
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => $primero->id])->assertRedirect();
    $codigo = postulacionDe($postulante, $convocatoria)?->codigo;

    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($postulante->user)->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => $segundo->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'datos']));

    $postulaciones = consultarSinAislamiento(fn () => Postulacion::query()->where('postulante_id', $postulante->id)->get());

    expect($postulaciones)->toHaveCount(1)
        ->and($postulaciones->first()->codigo)->toBe($codigo)
        ->and($postulaciones->first()->puesto_id)->toBe($primero->id);
});

test('si la postulación ya está enviada, iniciar otra redirige a su confirmación', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $puesto = puestoDe($convocatoria);
    $postulante = crearPostulante();
    enContextoGlobal(fn () => Postulacion::factory()->de($puesto)->enviada()->create(['postulante_id' => $postulante->id]));

    $this->actingAs($postulante->user)
        ->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => $puesto->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']));

    expect(versionesDe(postulacionDe($postulante, $convocatoria)))->toHaveCount(1);
});

test('la base de datos impide una segunda postulación del mismo postulante en la convocatoria', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad, cargos: ['Asistente administrativo', 'Chofer']);
    $postulante = crearPostulante();

    enContextoGlobal(fn () => Postulacion::factory()->de(puestoDe($convocatoria))->create(['postulante_id' => $postulante->id]));

    expect(fn () => enContextoGlobal(fn () => Postulacion::factory()->de(puestoDe($convocatoria, 1))->create(['postulante_id' => $postulante->id])))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('sin el correo verificado se redirige a la verificación', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante(User::factory()->unverified());

    $this->actingAs($postulante->user)->get(rutaDePostulacion('show', $convocatoria))->assertRedirect(route('verification.notice'));
    $this->actingAs($postulante->user)->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => puestoDe($convocatoria)->id])->assertRedirect(route('verification.notice'));

    expect(postulacionDe($postulante, $convocatoria))->toBeNull();
});

test('RRHH, evaluador y Súper Admin reciben 403', function (Closure $cuenta) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $usuario = $cuenta($municipalidad);

    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($usuario)->get(rutaDePostulacion('show', $convocatoria))->assertForbidden();
    $this->actingAs($usuario)->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => puestoDe($convocatoria)->id])->assertForbidden();
})->with([
    'RRHH' => [fn (Municipalidad $municipalidad): User => rrhhDeConvocatorias($municipalidad)],
    'evaluador' => [fn (Municipalidad $municipalidad): User => crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor())],
    'Súper Admin' => [fn (): User => superAdminConDobleFactor()],
]);

test('con el identificador de otra municipalidad la convocatoria responde 404', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->get(route('postulacion.show', [$otra->slug, $convocatoria->id]))->assertNotFound();
    $this->actingAs($postulante->user)->post(route('postulacion.store', [$otra->slug, $convocatoria->id]), ['puesto_id' => puestoDe($convocatoria)->id])->assertNotFound();

    expect(postulacionDe($postulante, $convocatoria))->toBeNull();
});

test('no se puede iniciar fuera de la postulación y se explica por qué', function (Closure $preparar, Closure $mensaje) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = $preparar($municipalidad);
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)
        ->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => puestoDe($convocatoria)->id])
        ->assertSessionHasErrors(['plazo' => $mensaje(convocatoriaFresca($convocatoria))]);

    expect(postulacionDe($postulante, $convocatoria))->toBeNull();
})->with([
    'publicada antes del inicio' => [
        function (Municipalidad $municipalidad) {
            $ahora = horaDeLaBd();

            return convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->addDay(), $ahora->addDays(3)));
        },
        fn ($convocatoria): string => 'La postulación abre el '.$convocatoria->postulacion_inicio_en->setTimezone('America/Lima')->format('d/m/Y \a \l\a\s H:i').'.',
    ],
    'cerrada' => [
        fn (Municipalidad $municipalidad) => convocatoriaAbierta($municipalidad, horaDeLaBd()->subMicrosecond()),
        fn ($convocatoria): string => mensajeDeCierre($convocatoria->postulacion_cierre_en),
    ],
    'municipalidad suspendida' => [
        function (Municipalidad $municipalidad) {
            $convocatoria = convocatoriaAbierta($municipalidad);
            $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida, 'suspendida_en' => horaDeLaBd()])->save();

            return $convocatoria;
        },
        fn (): string => 'La municipalidad está suspendida y no recibe postulaciones por ahora.',
    ],
]);

test('un puesto de otra convocatoria responde 422', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $otraConvocatoria = convocatoriaAbierta($municipalidad, cargos: ['Chofer']);
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)
        ->post(rutaDePostulacion('store', $convocatoria), ['puesto_id' => puestoDe($otraConvocatoria)->id])
        ->assertSessionHasErrors('puesto_id');

    expect(postulacionDe($postulante, $convocatoria))->toBeNull();
});

test('el asistente entrega la convocatoria, los puestos, la identidad y el paso, y explica por qué no se puede postular (T402)', function () {
    $municipalidad = Municipalidad::factory()->create();
    $abierta = convocatoriaAbierta($municipalidad);
    $cerrada = convocatoriaAbierta($municipalidad, horaDeLaBd()->subMicrosecond());
    $postulante = crearPostulante(datos: ['dni' => '45678912', 'nombres' => 'María Quispe Huamán']);

    $this->actingAs($postulante->user)->get(rutaDePostulacion('show', $abierta))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('postulacion/asistente')
            ->where('paso', 'puesto')
            ->where('postulacion', null)
            ->where('disponibilidad', ['puede_postular' => true, 'motivo' => null])
            ->where('convocatoria.estado_efectivo', 'en_postulacion')
            ->where('perfil.dni', '45678912')
            ->has('puestos', 1)
            ->has('puestos.0.requisitos', 1)
            ->has('hora_servidor')
            ->etc());

    app(MunicipalidadActual::class)->limpiar();
    $props = propsDeInertia($this->actingAs($postulante->user)->get(rutaDePostulacion('show', $cerrada)));

    expect($props['disponibilidad'])->toBe(['puede_postular' => false, 'motivo' => mensajeDeCierre(convocatoriaFresca($cerrada)->postulacion_cierre_en)]);
});
