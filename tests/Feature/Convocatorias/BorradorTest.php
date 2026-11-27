<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\GrupoRequisito;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\Requisito;

// Rojo esperado hasta T297: rutas, FormRequest, acciones y controladores del borrador
// (US1-1 a US1-4 y US1-6; FR-001 a FR-004).

/**
 * Datos válidos del formulario de un puesto, con dos requisitos (formación y experiencia).
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDePuesto(int $version, array $cambios = []): array
{
    return [
        'cargo' => 'Asistente administrativo',
        'unidad_organica' => 'Subgerencia de Recursos Humanos',
        'plazas' => 2,
        'remuneracion' => '2500.50',
        'lugar_prestacion' => 'Sede central de la municipalidad',
        'duracion_contrato' => 'Hasta el 31 de diciembre de 2026, renovable',
        'requisitos' => [
            ['grupo' => 'formacion', 'descripcion' => 'Bachiller en Administración.'],
            ['grupo' => 'experiencia_general', 'descripcion' => 'Dos años en el sector público o privado.'],
        ],
        'version' => $version,
        ...$cambios,
    ];
}

/**
 * Puestos de la convocatoria con sus requisitos, leídos sin aislamiento y en orden.
 *
 * @return list<Puesto>
 */
function puestosDe(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => Puesto::query()
        ->where('convocatoria_id', $convocatoria->id)
        ->with('requisitos')
        ->orderBy('orden')
        ->get()
        ->all());
}

test('un RRHH crea un borrador con código y objeto, y la creación se audita', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = rrhhDeConvocatorias($municipalidad);

    $respuesta = $this->actingAs($rrhh)->post(route('rrhh.convocatorias.store', $municipalidad), [
        'codigo' => 'CAS N.° 004-2026-MDS/CS',
        'objeto' => 'Contratar un asistente administrativo para la Subgerencia de Recursos Humanos.',
    ]);

    $convocatoria = consultarSinAislamiento(fn (): Convocatoria => Convocatoria::query()->sole());

    $respuesta->assertSessionHasNoErrors()->assertRedirect(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]));

    expect($convocatoria->tenant_id)->toBe($municipalidad->id)
        ->and($convocatoria->estado)->toBe(EstadoConvocatoria::Borrador)
        ->and($convocatoria->version)->toBe(1)
        ->and($convocatoria->publicada_en)->toBeNull();

    $auditorias = auditoriasDe('convocatoria.creada');

    expect($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->tenant_id)->toBe($municipalidad->id)
        ->and($auditorias[0]->actor_id)->toBe($rrhh->id)
        ->and($auditorias[0]->sujeto_id)->toBe($convocatoria->id)
        ->and($auditorias[0]->detalle)->toBe(['codigo' => 'CAS N.° 004-2026-MDS/CS']);
});

test('el código es único en la municipalidad y el mismo código se acepta en otra', function () {
    $propia = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    borradorDe($propia, ['codigo' => 'CAS N.° 001-2026']);
    $datos = ['codigo' => 'CAS N.° 001-2026', 'objeto' => 'Contratar personal.'];

    $this->actingAs(rrhhDeConvocatorias($propia))
        ->from(route('rrhh.convocatorias.create', $propia))
        ->post(route('rrhh.convocatorias.store', $propia), $datos)
        ->assertSessionHasErrors(['codigo' => 'Ya existe una convocatoria con este código en la municipalidad. Se necesita un código distinto.']);

    $this->actingAs(rrhhDeConvocatorias($otra))
        ->post(route('rrhh.convocatorias.store', $otra), $datos)
        ->assertSessionHasNoErrors();

    expect(consultarSinAislamiento(fn (): int => Convocatoria::query()->where('codigo', 'CAS N.° 001-2026')->count()))->toBe(2);
});

test('el código y el objeto son obligatorios y tienen un máximo', function () {
    $municipalidad = Municipalidad::factory()->create();

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.convocatorias.store', $municipalidad), ['codigo' => str_repeat('A', 61), 'objeto' => str_repeat('a', 1001)])
        ->assertSessionHasErrors(['codigo', 'objeto']);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.convocatorias.store', $municipalidad), ['codigo' => '', 'objeto' => ''])
        ->assertSessionHasErrors(['codigo', 'objeto']);

    expect(consultarSinAislamiento(fn (): int => Convocatoria::query()->count()))->toBe(0);
});

test('editar el borrador cambia sus datos, sube la versión y audita el antes y el después', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad, ['codigo' => 'CAS 001-2026']);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->patch(route('rrhh.convocatorias.update', [$municipalidad, $convocatoria]), [
            'codigo' => 'CAS 002-2026',
            'objeto' => 'Objeto corregido.',
            'bonificacion_discapacidad' => true,
            'bonificacion_ffaa' => false,
            'version' => 1,
        ])
        ->assertSessionHasNoErrors();

    $editada = convocatoriaFresca($convocatoria);

    expect($editada->codigo)->toBe('CAS 002-2026')
        ->and($editada->objeto)->toBe('Objeto corregido.')
        ->and($editada->bonificacion_ffaa)->toBeFalse()
        ->and($editada->version)->toBe(2);

    $auditoria = auditoriasDe('convocatoria.editada')[0];

    // El objeto es texto libre: se anota que cambió, sin su valor (data-model.md §Auditoría).
    expect(conClavesOrdenadas($auditoria->detalle))->toBe(conClavesOrdenadas([
        'seccion' => 'datos',
        'campos' => ['codigo', 'objeto', 'bonificacion_ffaa'],
        'antes' => ['codigo' => 'CAS 001-2026', 'bonificacion_ffaa' => true],
        'despues' => ['codigo' => 'CAS 002-2026', 'bonificacion_ffaa' => false],
    ]));
});

test('una versión desfasada da 422 en version y no pisa el cambio anterior', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad, ['codigo' => 'CAS 001-2026']);
    $rrhh = rrhhDeConvocatorias($municipalidad);
    $datos = ['codigo' => 'CAS 002-2026', 'objeto' => 'Objeto.', 'bonificacion_discapacidad' => true, 'bonificacion_ffaa' => true, 'version' => 1];

    $this->actingAs($rrhh)->patch(route('rrhh.convocatorias.update', [$municipalidad, $convocatoria]), $datos)->assertSessionHasNoErrors();

    $this->actingAs($rrhh)
        ->patch(route('rrhh.convocatorias.update', [$municipalidad, $convocatoria]), [...$datos, 'codigo' => 'CAS 003-2026'])
        ->assertSessionHasErrors(['version' => 'Otra persona cambió esta convocatoria mientras se editaba. Hay que recargar la página para ver los valores actuales.']);

    $this->actingAs($rrhh)
        ->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto(1))
        ->assertSessionHasErrors('version');

    expect(convocatoriaFresca($convocatoria)->codigo)->toBe('CAS 002-2026')
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(2)
        ->and(puestosDe($convocatoria))->toBe([]);
});

test('agregar un puesto guarda sus datos y los requisitos en el orden escrito', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto(1, [
            'requisitos' => [
                ['grupo' => 'experiencia_especifica', 'descripcion' => 'Un año en gestión de personal.'],
                ['grupo' => 'formacion', 'descripcion' => 'Bachiller en Administración.'],
                ['grupo' => 'conocimientos', 'descripcion' => 'Ofimática a nivel intermedio.'],
            ],
        ]))
        ->assertSessionHasNoErrors();

    [$puesto] = puestosDe($convocatoria);

    expect($puesto->tenant_id)->toBe($municipalidad->id)
        ->and($puesto->cargo)->toBe('Asistente administrativo')
        ->and($puesto->plazas)->toBe(2)
        ->and($puesto->remuneracion_centimos)->toBe(250050)
        ->and($puesto->orden)->toBe(1)
        ->and($puesto->requisitos->map(fn (Requisito $requisito): array => [$requisito->grupo, $requisito->descripcion, $requisito->orden])->all())->toBe([
            [GrupoRequisito::ExperienciaEspecifica, 'Un año en gestión de personal.', 1],
            [GrupoRequisito::Formacion, 'Bachiller en Administración.', 2],
            [GrupoRequisito::Conocimientos, 'Ofimática a nivel intermedio.', 3],
        ])
        ->and($puesto->requisitos->every(fn (Requisito $requisito): bool => $requisito->tenant_id === $municipalidad->id))->toBeTrue()
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(2)
        ->and(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Borrador);
});

test('editar un puesto conserva el id de los requisitos enviados, crea los nuevos y borra los ausentes', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);

    $this->actingAs($rrhh)->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto(1))->assertSessionHasNoErrors();

    [$puesto] = puestosDe($convocatoria);
    [$formacion, $experiencia] = $puesto->requisitos->all();

    $this->actingAs($rrhh)
        ->patch(route('rrhh.puestos.update', [$municipalidad, $convocatoria, $puesto]), datosDePuesto(2, [
            'cargo' => 'Especialista en recursos humanos',
            'remuneracion' => '3200',
            'requisitos' => [
                ['id' => $formacion->id, 'grupo' => 'formacion', 'descripcion' => 'Título en Administración.'],
                ['grupo' => 'cursos', 'descripcion' => 'Curso de gestión pública.'],
            ],
        ]))
        ->assertSessionHasNoErrors();

    [$editado] = puestosDe($convocatoria);

    expect($editado->id)->toBe($puesto->id)
        ->and($editado->cargo)->toBe('Especialista en recursos humanos')
        ->and($editado->remuneracion_centimos)->toBe(320000)
        ->and($editado->requisitos)->toHaveCount(2)
        ->and($editado->requisitos[0]->id)->toBe($formacion->id)
        ->and($editado->requisitos[0]->descripcion)->toBe('Título en Administración.')
        ->and($editado->requisitos[1]->grupo)->toBe(GrupoRequisito::Cursos)
        ->and(consultarSinAislamiento(fn (): bool => Requisito::query()->whereKey($experiencia->id)->exists()))->toBeFalse()
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(3);
});

test('un requisito de otro puesto no se puede reutilizar al editar', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);

    $this->actingAs($rrhh)->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto(1))->assertSessionHasNoErrors();
    $this->actingAs($rrhh)->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto(2))->assertSessionHasNoErrors();

    [$primero, $segundo] = puestosDe($convocatoria);

    $this->actingAs($rrhh)
        ->patch(route('rrhh.puestos.update', [$municipalidad, $convocatoria, $primero]), datosDePuesto(3, [
            'requisitos' => [['id' => $segundo->requisitos[0]->id, 'grupo' => 'formacion', 'descripcion' => 'Robado.']],
        ]))
        ->assertSessionHasErrors('requisitos');

    expect(puestosDe($convocatoria)[1]->requisitos[0]->descripcion)->toBe('Bachiller en Administración.');
});

test('reordenar y quitar puestos', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);

    foreach (['Primero', 'Segundo', 'Tercero'] as $indice => $cargo) {
        $this->actingAs($rrhh)
            ->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto($indice + 1, ['cargo' => $cargo]))
            ->assertSessionHasNoErrors();
    }

    [$primero, $segundo, $tercero] = puestosDe($convocatoria);

    $this->actingAs($rrhh)
        ->post(route('rrhh.puestos.ordenar', [$municipalidad, $convocatoria]), ['ids' => [$tercero->id, $primero->id, $segundo->id], 'version' => 4])
        ->assertSessionHasNoErrors();

    expect(array_map(fn (Puesto $puesto): string => $puesto->cargo, puestosDe($convocatoria)))->toBe(['Tercero', 'Primero', 'Segundo']);

    $this->actingAs($rrhh)
        ->post(route('rrhh.puestos.ordenar', [$municipalidad, $convocatoria]), ['ids' => [$tercero->id, $primero->id], 'version' => 5])
        ->assertSessionHasErrors('ids');

    $this->actingAs($rrhh)
        ->delete(route('rrhh.puestos.destroy', [$municipalidad, $convocatoria, $primero]), ['version' => 5])
        ->assertSessionHasNoErrors();

    expect(array_map(fn (Puesto $puesto): string => $puesto->cargo, puestosDe($convocatoria)))->toBe(['Tercero', 'Segundo'])
        ->and(consultarSinAislamiento(fn (): int => Requisito::query()->where('puesto_id', $primero->id)->count()))->toBe(0)
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(6);
});

test('se rechazan 0 plazas, remuneración 0, más de dos decimales y un puesto sin requisito de formación', function (array $cambios, string $campo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto(1, $cambios))
        ->assertSessionHasErrors($campo);

    expect(puestosDe($convocatoria))->toBe([])
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(1);
})->with([
    '0 plazas' => [['plazas' => 0], 'plazas'],
    '100 plazas' => [['plazas' => 100], 'plazas'],
    'remuneración 0' => [['remuneracion' => '0'], 'remuneracion'],
    'más de dos decimales' => [['remuneracion' => '2500.505'], 'remuneracion'],
    'sin requisito de formación' => [['requisitos' => [['grupo' => 'cursos', 'descripcion' => 'Curso de ofimática.']]], 'requisitos'],
    'sin requisitos' => [['requisitos' => []], 'requisitos'],
    'grupo inexistente' => [['requisitos' => [['grupo' => 'formacion', 'descripcion' => 'Bachiller.'], ['grupo' => 'idiomas', 'descripcion' => 'Inglés.']]], 'requisitos.1.grupo'],
    'descripción de más de 500' => [['requisitos' => [['grupo' => 'formacion', 'descripcion' => str_repeat('a', 501)]]], 'requisitos.0.descripcion'],
]);

test('eliminar un borrador quita sus puestos y requisitos y se audita', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);

    $this->actingAs($rrhh)->post(route('rrhh.puestos.store', [$municipalidad, $convocatoria]), datosDePuesto(1))->assertSessionHasNoErrors();

    $this->actingAs($rrhh)
        ->delete(route('rrhh.convocatorias.destroy', [$municipalidad, $convocatoria]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('rrhh.convocatorias.index', $municipalidad));

    expect(convocatoriaFresca($convocatoria))->toBeNull()
        ->and(consultarSinAislamiento(fn (): int => Puesto::query()->count() + Requisito::query()->count()))->toBe(0)
        ->and(auditoriasDe('convocatoria.eliminada'))->toHaveCount(1)
        ->and(auditoriasDe('convocatoria.eliminada')[0]->sujeto_id)->toBe($convocatoria->id);
});

test('una convocatoria que alguna vez se publicó no se elimina', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enContextoGlobal(fn (): Convocatoria => Convocatoria::factory()->publicada()->create(['tenant_id' => $municipalidad->id]));

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->from(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]))
        ->delete(route('rrhh.convocatorias.destroy', [$municipalidad, $convocatoria]))
        ->assertSessionHasErrors(['convocatoria' => 'Una convocatoria que se publicó no se puede eliminar.']);

    expect(convocatoriaFresca($convocatoria))->not->toBeNull()
        ->and(auditoriasDe('convocatoria.eliminada'))->toBe([]);
});

test('eliminar un borrador que es origen de una copia deja la copia con origen_id nulo', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = borradorDe($municipalidad);
    $copia = enContextoGlobal(function () use ($municipalidad, $origen): Convocatoria {
        $copia = Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]);
        $copia->forceFill(['origen_id' => $origen->id])->save();

        return $copia;
    });

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->delete(route('rrhh.convocatorias.destroy', [$municipalidad, $origen]))
        ->assertSessionHasNoErrors();

    expect(convocatoriaFresca($origen))->toBeNull()
        ->and(convocatoriaFresca($copia)?->origen_id)->toBeNull();
});
