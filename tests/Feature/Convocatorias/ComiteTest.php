<?php

use App\Enums\CargoComite;
use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Database\QueryException;

// Rojo esperado hasta T313 (GuardarComite) y T366 (ReemplazarMiembroComite): comité de
// selección con su resolución (US2-6; FR-013, FR-014, R-75).

/**
 * Tres miembros activos de la municipalidad (un RRHH y dos evaluadores) y un cuarto para
 * el representante o los reemplazos.
 *
 * @return array{0: User, 1: User, 2: User, 3: User}
 */
function personalDelComite(Municipalidad $municipalidad): array
{
    return [
        crearUsuarioGlobal(User::factory()->rrhh($municipalidad)),
        crearUsuarioGlobal(User::factory()->evaluador($municipalidad)),
        crearUsuarioGlobal(User::factory()->evaluador($municipalidad)),
        crearUsuarioGlobal(User::factory()->evaluador($municipalidad)),
    ];
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeComite(array $personal, int $version = 1, array $cambios = []): array
{
    return [
        'presidente_id' => $personal[0]->id,
        'secretario_id' => $personal[1]->id,
        'vocal_id' => $personal[2]->id,
        'representante_id' => null,
        'resolucion_numero' => 'Resolución de Gerencia Municipal N.° 045-2026-GM/MDS',
        'resolucion_fecha' => '2026-11-20',
        'version' => $version,
        ...$cambios,
    ];
}

/**
 * Miembros vigentes de la convocatoria, por cargo.
 *
 * @return array<string, int>
 */
function comiteVigente(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => ComiteMiembro::query()
        ->where('convocatoria_id', $convocatoria->id)
        ->whereNull('reemplazado_en')
        ->get()
        ->mapWithKeys(fn (ComiteMiembro $miembro): array => [$miembro->cargo->value => $miembro->user_id])
        ->sortKeys()
        ->all());
}

test('guarda presidente, secretario y vocal con la resolución; el representante es opcional', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $personal = personalDelComite($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);

    $this->actingAs($rrhh)
        ->put(route('rrhh.comite.update', [$municipalidad, $convocatoria]), datosDeComite($personal))
        ->assertSessionHasNoErrors();

    expect(comiteVigente($convocatoria))->toBe([
        'presidente' => $personal[0]->id,
        'secretario' => $personal[1]->id,
        'vocal' => $personal[2]->id,
    ])->and(auditoriasDe('comite.miembro_asignado'))->toHaveCount(3);

    $miembro = consultarSinAislamiento(fn (): ComiteMiembro => ComiteMiembro::query()->where('cargo', 'presidente')->sole());

    expect($miembro->resolucion_numero)->toBe('Resolución de Gerencia Municipal N.° 045-2026-GM/MDS')
        ->and($miembro->resolucion_fecha->toDateString())->toBe('2026-11-20')
        ->and($miembro->tenant_id)->toBe($municipalidad->id);

    // En borrador, guardar otra vez reemplaza el comité entero, con el representante.
    $this->actingAs($rrhh)
        ->put(route('rrhh.comite.update', [$municipalidad, $convocatoria]), datosDeComite($personal, 2, ['representante_id' => $personal[3]->id]))
        ->assertSessionHasNoErrors();

    expect(comiteVigente($convocatoria))->toHaveCount(4)
        ->and(consultarSinAislamiento(fn (): int => ComiteMiembro::query()->count()))->toBe(4);
});

test('se rechaza un comité incompleto, con personas repetidas o sin resolución', function (Closure $cambios, string $campo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $personal = personalDelComite($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.comite.update', [$municipalidad, $convocatoria]), datosDeComite($personal, 1, $cambios($personal)))
        ->assertSessionHasErrors($campo);

    expect(comiteVigente($convocatoria))->toBe([]);
})->with([
    'sin vocal' => [fn (array $personal): array => ['vocal_id' => null], 'vocal_id'],
    'misma persona en dos cargos' => [fn (array $personal): array => ['secretario_id' => $personal[0]->id], 'secretario_id'],
    'representante repetido' => [fn (array $personal): array => ['representante_id' => $personal[2]->id], 'representante_id'],
    'sin número de resolución' => [fn (array $personal): array => ['resolucion_numero' => ''], 'resolucion_numero'],
    'número de más de 80' => [fn (array $personal): array => ['resolucion_numero' => str_repeat('R', 81)], 'resolucion_numero'],
    'sin fecha de resolución' => [fn (array $personal): array => ['resolucion_fecha' => ''], 'resolucion_fecha'],
]);

test('se rechaza a un usuario desactivado, de otra municipalidad o postulante', function (Closure $crearUsuario) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $personal = personalDelComite($municipalidad);
    $ajeno = $crearUsuario($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.comite.update', [$municipalidad, $convocatoria]), datosDeComite($personal, 1, ['vocal_id' => $ajeno->id]))
        ->assertSessionHasErrors(['vocal_id' => 'Debe ser una persona del personal activo de la municipalidad.']);

    expect(comiteVigente($convocatoria))->toBe([]);
})->with([
    'desactivado' => [fn (Municipalidad $municipalidad): User => crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->desactivado())],
    'de otra municipalidad' => [fn (): User => crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create()))],
    'postulante' => [fn (): User => crearPostulante()->user],
]);

test('los UNIQUE de vigentes impiden dos presidentes y una persona en dos cargos', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    [$uno, $dos] = personalDelComite($municipalidad);

    enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $uno->id, 'cargo' => CargoComite::Presidente]));

    expect(fn () => enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $dos->id, 'cargo' => CargoComite::Presidente])))
        ->toThrow(QueryException::class)
        ->and(fn () => enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $uno->id, 'cargo' => CargoComite::Vocal])))
        ->toThrow(QueryException::class);

    // Un miembro reemplazado deja libres su cargo y su persona.
    enContextoGlobal(fn () => ComiteMiembro::query()->where('cargo', 'presidente')->update(['reemplazado_en' => '2026-11-26 00:00:00']));

    enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $dos->id, 'cargo' => CargoComite::Presidente]));
    enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $uno->id, 'cargo' => CargoComite::Vocal]));

    expect(comiteVigente($convocatoria))->toBe(['presidente' => $dos->id, 'vocal' => $uno->id]);
});

/**
 * Convocatoria publicada con su comité vigente.
 *
 * @return array{0: Convocatoria, 1: array{0: User, 1: User, 2: User, 3: User}}
 */
function publicadaConComite(Municipalidad $municipalidad): array
{
    $personal = personalDelComite($municipalidad);

    $convocatoria = enContextoGlobal(function () use ($municipalidad, $personal): Convocatoria {
        $convocatoria = Convocatoria::factory()->completa(horaDeLaBd())->publicada()->create(['tenant_id' => $municipalidad->id]);

        foreach ([CargoComite::Presidente, CargoComite::Secretario, CargoComite::Vocal] as $indice => $cargo) {
            ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $personal[$indice]->id, 'cargo' => $cargo]);
        }

        return $convocatoria->refresh();
    });

    return [$convocatoria, $personal];
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeReemplazo(User $nuevo, int $version = 1, array $cambios = []): array
{
    return [
        'cargo' => 'vocal',
        'user_id' => $nuevo->id,
        'resolucion_numero' => 'Resolución de Gerencia Municipal N.° 052-2026-GM/MDS',
        'resolucion_fecha' => '2026-11-25',
        'version' => $version,
        ...$cambios,
    ];
}

test('después de publicar, reemplazar un miembro cierra su fila con la hora de la BD y crea la nueva', function () {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $personal] = publicadaConComite($municipalidad);
    $antes = horaDeLaBd();

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.comite.reemplazar', [$municipalidad, $convocatoria]), datosDeReemplazo($personal[3]))
        ->assertSessionHasNoErrors();

    $anterior = consultarSinAislamiento(fn (): ComiteMiembro => ComiteMiembro::query()->where('user_id', $personal[2]->id)->sole());
    $nuevo = consultarSinAislamiento(fn (): ComiteMiembro => ComiteMiembro::query()->where('user_id', $personal[3]->id)->sole());

    expect($anterior->reemplazado_en)->not->toBeNull()
        ->and($anterior->reemplazado_en->greaterThanOrEqualTo($antes))->toBeTrue()
        ->and($anterior->reemplazado_en->lessThanOrEqualTo(horaDeLaBd()))->toBeTrue()
        ->and($nuevo->reemplazado_en)->toBeNull()
        ->and($nuevo->cargo)->toBe(CargoComite::Vocal)
        ->and($nuevo->resolucion_numero)->toBe('Resolución de Gerencia Municipal N.° 052-2026-GM/MDS')
        ->and(comiteVigente($convocatoria)['vocal'])->toBe($personal[3]->id)
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(2);

    $auditoria = auditoriasDe('comite.miembro_reemplazado');

    expect($auditoria)->toHaveCount(1)
        ->and(conClavesOrdenadas($auditoria[0]->detalle))->toBe(conClavesOrdenadas([
            'cargo' => 'vocal',
            'anterior_user_id' => $personal[2]->id,
            'nuevo_user_id' => $personal[3]->id,
        ]));
});

test('el reemplazo rechaza a una persona que ya está en otro cargo, desactivada o de otra municipalidad', function (Closure $nuevo) {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $personal] = publicadaConComite($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.comite.reemplazar', [$municipalidad, $convocatoria]), datosDeReemplazo($nuevo($municipalidad, $personal)))
        ->assertSessionHasErrors('user_id');

    expect(comiteVigente($convocatoria)['vocal'])->toBe($personal[2]->id)
        ->and(auditoriasDe('comite.miembro_reemplazado'))->toBe([]);
})->with([
    'ya es presidente' => [fn (Municipalidad $municipalidad, array $personal): User => $personal[0]],
    'desactivado' => [fn (Municipalidad $municipalidad): User => crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->desactivado())],
    'de otra municipalidad' => [fn (): User => crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create()))],
]);

test('en borrador el reemplazo se rechaza: el comité se cambia con su formulario', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $personal = personalDelComite($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.comite.reemplazar', [$municipalidad, $convocatoria]), datosDeReemplazo($personal[3]))
        ->assertSessionHasErrors(['version' => 'En un borrador, el comité se cambia desde su formulario.']);

    expect(comiteVigente($convocatoria))->toBe([]);
});

test('en una convocatoria publicada el comité no se cambia con el formulario del borrador', function () {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $personal] = publicadaConComite($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.comite.update', [$municipalidad, $convocatoria]), datosDeComite([$personal[3], $personal[1], $personal[2]]))
        ->assertSessionHasErrors('version');

    expect(comiteVigente($convocatoria)['presidente'])->toBe($personal[0]->id);
});
