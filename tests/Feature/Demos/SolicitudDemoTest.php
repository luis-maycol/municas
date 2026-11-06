<?php

use App\Enums\EstadoSolicitudDemo;
use App\Models\Auditoria;
use App\Models\SolicitudDemo;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

// Rojo esperado hasta T181: modelo (T178), limitador (T179), FormRequest y acción (T180) y ruta `demo.store` (T181).

const TOAST_DEMO_RECIBIDA = ['type' => 'success', 'message' => 'Recibimos tu solicitud; te escribiremos al correo que indicaste.'];

beforeEach(function () {
    Notification::fake();
    Mail::fake();
});

test('una solicitud válida se guarda pendiente con la hora de la BD, la política aceptada y su auditoría, sin correos', function () {
    $reloj = app(RelojDeBaseDeDatos::class);
    $antes = $reloj->ahora();

    $this->post(route('demo.store'), datosDeDemo(['correo' => '  Rosa.Huaman@MuniCarmenAlto.gob.pe ']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'))
        ->assertInertiaFlash('toast', TOAST_DEMO_RECIBIDA);

    $despues = $reloj->ahora();
    $solicitud = SolicitudDemo::query()->sole();

    expect($solicitud->estado)->toBe(EstadoSolicitudDemo::Pendiente)
        ->and($solicitud->nombre)->toBe('Rosa Huamán Quispe')
        ->and($solicitud->cargo)->toBe('Jefa de Recursos Humanos')
        ->and($solicitud->municipalidad_declarada)->toBe('Municipalidad Distrital de Carmen Alto')
        ->and($solicitud->correo)->toBe('rosa.huaman@municarmenalto.gob.pe')
        ->and($solicitud->celular)->toBe('987654321')
        ->and($solicitud->politica_version)->toBe(config('municas.politica_privacidad_version'))
        ->and($solicitud->recibida_en->betweenIncluded($antes, $despues))->toBeTrue()
        ->and($solicitud->politica_aceptada_en->betweenIncluded($antes, $despues))->toBeTrue()
        ->and($solicitud->anonimizada_en)->toBeNull();

    $auditoria = consultarSinAislamiento(fn (): Auditoria => Auditoria::query()->where('accion', 'demo.recibida')->sole());

    expect($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->actor_id)->toBeNull()
        ->and($auditoria->detalle)->toBe(['solicitud_id' => $solicitud->id]);

    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

test('el celular es opcional', function () {
    $this->post(route('demo.store'), datosDeDemo(['celular' => '']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    expect(SolicitudDemo::query()->sole()->celular)->toBeNull();
});

test('un campo inválido responde con su error y no guarda nada', function (string $campo, mixed $valor) {
    $datos = $valor === null ? array_diff_key(datosDeDemo(), [$campo => true]) : datosDeDemo([$campo => $valor]);

    $this->post(route('demo.store'), $datos)->assertSessionHasErrors($campo);

    expect(SolicitudDemo::query()->count())->toBe(0)
        ->and(consultarSinAislamiento(fn (): int => Auditoria::query()->where('accion', 'demo.recibida')->count()))->toBe(0);
})->with([
    'nombre vacío' => ['nombre', ''],
    'nombre de 151' => ['nombre', str_repeat('a', 151)],
    'cargo vacío' => ['cargo', ''],
    'cargo de 101' => ['cargo', str_repeat('a', 101)],
    'municipalidad vacía' => ['municipalidad_declarada', ''],
    'municipalidad de 201' => ['municipalidad_declarada', str_repeat('a', 201)],
    'correo inválido' => ['correo', 'rosa.huaman'],
    'celular que no empieza con 9' => ['celular', '812345678'],
    'celular de 8 dígitos' => ['celular', '91234567'],
    'mensaje vacío' => ['mensaje', ''],
    'mensaje de 2001' => ['mensaje', str_repeat('a', 2001)],
    'política no aceptada' => ['acepta_politica', null],
]);

test('los máximos permitidos se aceptan', function () {
    $this->post(route('demo.store'), datosDeDemo([
        'nombre' => str_repeat('a', 150),
        'cargo' => str_repeat('a', 100),
        'municipalidad_declarada' => str_repeat('a', 200),
        'mensaje' => str_repeat('a', 2000),
    ]))->assertSessionHasNoErrors();

    expect(SolicitudDemo::query()->count())->toBe(1);
});

test('un correo repetido de otra solicitud pendiente se registra igual', function () {
    $this->post(route('demo.store'), datosDeDemo())->assertSessionHasNoErrors();
    $this->post(route('demo.store'), datosDeDemo(['nombre' => 'Juan Pérez Rojas']))->assertSessionHasNoErrors();

    expect(SolicitudDemo::query()->where('correo', 'rosa.huaman@municarmenalto.gob.pe')->count())->toBe(2);
});
