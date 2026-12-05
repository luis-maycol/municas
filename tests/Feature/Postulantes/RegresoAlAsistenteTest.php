<?php

use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use Inertia\Testing\AssertableInertia;

// T450: tras agregar formación o experiencia desde el asistente, volver a él. El destino viaja
// como el ID de la convocatoria (`regreso`), nunca como URL, y solo vale si el postulante en
// sesión tiene una postulación en ella.

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaAbierta($this->municipalidad);
    $this->postulante = crearPostulante();
});

function conPostulacion(Postulante $postulante): void
{
    $convocatoria = test()->convocatoria;

    enContextoGlobal(fn () => Postulacion::factory()
        ->de(puestoDe($convocatoria))
        ->borrador()
        ->create(['postulante_id' => $postulante->id]));
}

dataset('altas_del_perfil', [
    'formación' => ['formaciones', 'postulante/formacion/create', fn (): array => [
        'nivel' => 'universitario',
        'institucion' => 'Universidad Nacional San Cristobal de Huamanga',
        'carrera' => 'Ingenieria de Sistemas',
        'fecha_obtencion' => '2020-12-15',
    ]],
    'experiencia' => ['experiencias', 'postulante/experiencia/create', fn (): array => [
        'entidad' => 'Municipalidad Distrital de Carmen Alto',
        'cargo' => 'Asistente administrativo',
        'funciones' => 'Tramite documentario',
        'fecha_inicio' => '2021-03-01',
        'fecha_fin' => '2023-02-28',
        'actual' => false,
        'es_sector_publico' => true,
    ]],
]);

test('desde el asistente, el alta recibe el regreso y al guardar vuelve al paso Expediente', function (string $recurso, string $componente, array $datos) {
    conPostulacion($this->postulante);
    $consulta = "?regreso={$this->convocatoria->id}";
    $this->actingAs($this->postulante->user);

    $this->get("/postulante/{$recurso}/create{$consulta}")
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component($componente)
            ->where('regreso', ['municipalidad' => $this->municipalidad->slug, 'convocatoria' => $this->convocatoria->id]));

    $this->post("/postulante/{$recurso}{$consulta}", $datos)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $this->convocatoria, ['paso' => 'expediente']));

    expect($this->postulante->{$recurso}()->count())->toBe(1);
})->with('altas_del_perfil');

test('un regreso que no es de una postulación propia se ignora y el alta termina en el perfil', function (string $recurso, string $componente, array $datos, string $consulta) {
    // La postulación de la convocatoria es de otro postulante.
    conPostulacion(crearPostulante());
    $consulta = str_replace('{id}', (string) $this->convocatoria->id, $consulta);
    $this->actingAs($this->postulante->user);

    $this->get("/postulante/{$recurso}/create{$consulta}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component($componente)->where('regreso', null));

    $this->post("/postulante/{$recurso}{$consulta}", $datos)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('postulante.perfil.show'));
})->with('altas_del_perfil')->with([
    'sin regreso' => '',
    'de otro postulante' => '?regreso={id}',
    'inexistente' => '?regreso=999999',
    'una URL externa' => '?regreso=https%3A%2F%2Fejemplo.test',
    'una lista' => '?regreso[]={id}',
]);
