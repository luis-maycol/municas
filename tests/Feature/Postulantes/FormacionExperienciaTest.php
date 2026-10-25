<?php

use App\Enums\NivelFormacion;
use App\Models\ExperienciaLaboral;
use App\Models\FormacionAcademica;
use App\Models\Postulante;

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeFormacion(array $cambios = []): array
{
    return [
        'nivel' => 'universitario',
        'institucion' => 'Universidad Nacional San Cristobal de Huamanga',
        'carrera' => 'Ingenieria de Sistemas',
        'fecha_obtencion' => '2020-12-15',
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeExperiencia(array $cambios = []): array
{
    return [
        'entidad' => 'Municipalidad Distrital de Carmen Alto',
        'cargo' => 'Asistente administrativo',
        'funciones' => 'Tramite documentario',
        'fecha_inicio' => '2021-03-01',
        'fecha_fin' => '2023-02-28',
        'actual' => false,
        'es_sector_publico' => true,
        ...$cambios,
    ];
}

test('el postulante registra, edita y elimina su propia formación', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->post('/postulante/formaciones', datosDeFormacion())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $formacion = $postulante->formaciones()->sole();
    expect($formacion->nivel)->toBe(NivelFormacion::Universitario);

    $this->actingAs($postulante->user)->put("/postulante/formaciones/{$formacion->id}", datosDeFormacion(['carrera' => 'Ciencias de la Computacion']))
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    expect($formacion->fresh()->carrera)->toBe('Ciencias de la Computacion');

    $this->actingAs($postulante->user)->delete("/postulante/formaciones/{$formacion->id}")->assertRedirect();
    expect(FormacionAcademica::query()->whereKey($formacion->id)->exists())->toBeFalse();
});

test('el postulante registra, edita y elimina su propia experiencia', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->post('/postulante/experiencias', datosDeExperiencia())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $experiencia = $postulante->experiencias()->sole();

    $this->actingAs($postulante->user)->put("/postulante/experiencias/{$experiencia->id}", datosDeExperiencia(['fecha_fin' => null, 'actual' => true]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    expect($experiencia->fresh())->actual->toBeTrue()->fecha_fin->toBeNull();

    $this->actingAs($postulante->user)->delete("/postulante/experiencias/{$experiencia->id}")->assertRedirect();
    expect(ExperienciaLaboral::query()->whereKey($experiencia->id)->exists())->toBeFalse();
});

test('la formación o experiencia de otro postulante responde 404 y no cambia', function (string $ruta, Closure $crear, array $datos) {
    $duenio = crearPostulante();
    $otro = crearPostulante();
    $registro = $crear($duenio);
    $antes = $registro->fresh()->toArray();

    $this->actingAs($otro->user)->put("/postulante/{$ruta}/{$registro->id}", $datos)->assertNotFound();
    $this->actingAs($otro->user)->delete("/postulante/{$ruta}/{$registro->id}")->assertNotFound();

    expect($registro->fresh()->toArray())->toBe($antes);
})->with([
    'formación' => ['formaciones', fn (Postulante $duenio) => FormacionAcademica::factory()->for($duenio)->create(), datosDeFormacion(['carrera' => 'Ajena'])],
    'experiencia' => ['experiencias', fn (Postulante $duenio) => ExperienciaLaboral::factory()->for($duenio)->create(), datosDeExperiencia(['cargo' => 'Ajeno'])],
]);

test('la formación sin un campo obligatorio responde 422', function (string $campo) {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->postJson('/postulante/formaciones', datosDeFormacion([$campo => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect($postulante->formaciones()->count())->toBe(0);
})->with(['nivel', 'institucion', 'carrera', 'fecha_obtencion']);

test('la experiencia sin fecha de fin ni marca actual responde 422', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->postJson('/postulante/experiencias', datosDeExperiencia(['fecha_fin' => null, 'actual' => false]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fecha_fin');

    expect($postulante->experiencias()->count())->toBe(0);
});

test('la experiencia con fecha de fin anterior a la de inicio responde 422', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->postJson('/postulante/experiencias', datosDeExperiencia(['fecha_inicio' => '2023-01-01', 'fecha_fin' => '2022-12-31']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fecha_fin');

    expect($postulante->experiencias()->count())->toBe(0);
});

test('la 21.ª formación se rechaza indicando el tope de 20', function () {
    $postulante = crearPostulante();
    FormacionAcademica::factory()->count(20)->for($postulante)->create();

    $respuesta = $this->actingAs($postulante->user)->postJson('/postulante/formaciones', datosDeFormacion())
        ->assertUnprocessable();

    expect(json_encode($respuesta->json('errors'), JSON_UNESCAPED_UNICODE))->toContain('20')
        ->and($postulante->formaciones()->count())->toBe(20);
});

test('la 31.ª experiencia se rechaza indicando el tope de 30', function () {
    $postulante = crearPostulante();
    ExperienciaLaboral::factory()->count(30)->for($postulante)->create();

    $respuesta = $this->actingAs($postulante->user)->postJson('/postulante/experiencias', datosDeExperiencia())
        ->assertUnprocessable();

    expect(json_encode($respuesta->json('errors'), JSON_UNESCAPED_UNICODE))->toContain('30')
        ->and($postulante->experiencias()->count())->toBe(30);
});

test('la formación y la experiencia siguen en el perfil tras cerrar sesión y volver a entrar', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->post('/postulante/formaciones', datosDeFormacion());
    $this->actingAs($postulante->user)->post('/postulante/experiencias', datosDeExperiencia());
    $this->post(route('logout'));
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $postulante->user->email, 'password' => 'password']);

    $this->get('/postulante/perfil')
        ->assertOk()
        ->assertSee('Universidad Nacional San Cristobal de Huamanga')
        ->assertSee('Municipalidad Distrital de Carmen Alto');
});
