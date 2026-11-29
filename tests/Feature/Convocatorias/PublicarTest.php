<?php

use App\Actions\Convocatorias\PublicarConvocatoria;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoMunicipalidad;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\Requisito;
use App\Services\DiasHabiles;
use App\Services\MetricasDeUso;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T318: PublicarConvocatoria, LimitesDelPlan ampliado (T317) y la ruta
// rrhh.convocatorias.publicar (US2-1, US2-5, US2-8, US2-9; FR-009, FR-019 a FR-021, SC-001).

beforeEach(function () {
    Storage::fake('archivos');
});

function publicar(Municipalidad $municipalidad, Convocatoria $convocatoria, ?int $version = null): TestResponse
{
    return test()->actingAs(rrhhDeConvocatorias($municipalidad))
        ->from(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]))
        ->post(route('rrhh.convocatorias.publicar', [$municipalidad, $convocatoria]), ['version' => $version ?? $convocatoria->version]);
}

/**
 * Mensajes de la lista de faltantes (`faltantes.0`, `faltantes.1`…) de la sesión.
 *
 * @return list<string>
 */
function faltantesDeLaSesion(): array
{
    $errores = session('errors')?->getBag('default')->toArray() ?? [];

    return collect($errores)
        ->filter(fn (array $mensajes, string $clave): bool => str_starts_with($clave, 'faltantes.'))
        ->flatten()
        ->values()
        ->all();
}

function municipalidadConLimiteDeConvocatorias(int $maximo): Municipalidad
{
    return Municipalidad::factory()->create(['plan_id' => Plan::factory()->create(['max_convocatorias_activas' => $maximo])->id]);
}

test('publicar un borrador completo lo deja publicado con la hora de la BD y se audita', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    $convocatoria = borradorCompleto($municipalidad);
    $antes = horaDeLaBd();

    publicar($municipalidad, $convocatoria)->assertSessionHasNoErrors()->assertRedirect();

    $publicada = convocatoriaFresca($convocatoria);

    expect($publicada->estado)->toBe(EstadoConvocatoria::Publicada)
        ->and($publicada->publicada_en->greaterThanOrEqualTo($antes))->toBeTrue()
        ->and($publicada->publicada_en->lessThanOrEqualTo(horaDeLaBd()))->toBeTrue()
        ->and($publicada->version)->toBe($convocatoria->version + 1);

    $auditoria = auditoriasDe('convocatoria.publicada');

    expect($auditoria)->toHaveCount(1)
        ->and(conClavesOrdenadas($auditoria[0]->detalle))->toBe(['estado_anterior' => 'borrador', 'estado_nuevo' => 'publicada'])
        ->and($auditoria[0]->tenant_id)->toBe($municipalidad->id);
});

test('un borrador vacío se rechaza con la lista completa de lo que falta', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    $convocatoria = borradorDe($municipalidad);

    publicar($municipalidad, $convocatoria)->assertSessionHasErrors();

    expect(faltantesDeLaSesion())->toBe([
        'Falta al menos un puesto con sus requisitos.',
        'Falta completar el cronograma: todas las etapas son obligatorias para publicar.',
        'Falta la configuración de la evaluación: peso y puntajes de la evaluación curricular y de la entrevista.',
        'Falta el comité de selección completo: presidente, secretario y vocal con su resolución.',
        'Faltan las bases en PDF verificadas.',
    ])->and(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Borrador)
        ->and(auditoriasDe('convocatoria.publicada'))->toBe([]);
});

test('el detalle del panel muestra la misma lista de faltantes', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    $convocatoria = borradorDe($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->get(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('faltantes_para_publicar', 5)->where('edicion', 'libre'));
});

test('un puesto sin requisito de formación también cuenta como faltante', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    $convocatoria = borradorCompleto($municipalidad);
    enContextoGlobal(fn () => Requisito::query()->update(['grupo' => 'cursos']));

    publicar($municipalidad, $convocatoria)->assertSessionHasErrors();

    expect(faltantesDeLaSesion())->toBe(['El puesto «Asistente administrativo» no tiene ningún requisito de formación académica.']);
});

test('una difusión de 7 días hábiles se rechaza diciendo cuántos faltan', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    $convocatoria = borradorCompleto($municipalidad);
    // Se adelanta el inicio de la difusión, un día a la vez, hasta tener 7 días hábiles.
    $fin = $convocatoria->difusion_fin_en;
    $inicio = $fin->subDay()->setTime(13, 0);

    while ((new DiasHabiles)->entre($inicio, $fin) < 7) {
        $inicio = $inicio->subDay();
    }

    enContextoGlobal(fn () => $convocatoria->forceFill(['difusion_inicio_en' => $inicio])->save());

    publicar($municipalidad, $convocatoria)->assertSessionHasErrors();

    expect(faltantesDeLaSesion())->toHaveCount(1)
        ->and(faltantesDeLaSesion()[0])->toContain('faltan 3');
});

test('se rechaza un inicio de postulación que ya pasó según la hora de la BD', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    // Cronograma que empezó hace 16 días: la postulación ya abrió ayer.
    $convocatoria = borradorCompleto($municipalidad, desde: horaDeLaBd()->subDays(16));

    publicar($municipalidad, $convocatoria)
        ->assertSessionHasErrors(['version' => 'El inicio de la postulación ya pasó: debe ser posterior a la hora actual para publicar.']);

    expect(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Borrador);
});

test('una municipalidad suspendida no publica: solo lectura en la ruta y rechazo en la acción', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    $convocatoria = borradorCompleto($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);
    $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida])->save();

    $this->actingAs($rrhh)
        ->post(route('rrhh.convocatorias.publicar', [$municipalidad, $convocatoria]), ['version' => $convocatoria->version])
        ->assertForbidden();

    app(MunicipalidadActual::class)->establecer($municipalidad);

    expect(fn () => app(PublicarConvocatoria::class)->ejecutar($convocatoria, $convocatoria->version))
        ->toThrow(ValidationException::class, 'La municipalidad no está activa: no se puede publicar.');

    expect(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Borrador);
});

test('una municipalidad de baja no publica', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    $convocatoria = borradorCompleto($municipalidad);
    $municipalidad->forceFill(['estado' => EstadoMunicipalidad::DeBaja, 'dada_de_baja_en' => horaDeLaBd()])->save();

    app(MunicipalidadActual::class)->establecer($municipalidad);

    expect(fn () => app(PublicarConvocatoria::class)->ejecutar($convocatoria, $convocatoria->version))
        ->toThrow(ValidationException::class);

    expect(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Borrador);
});

test('con el límite alcanzado se rechaza dando el límite sin nombrar el plan', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(1);
    enContextoGlobal(fn () => Convocatoria::factory()->enPostulacion()->create(['tenant_id' => $municipalidad->id]));
    $convocatoria = borradorCompleto($municipalidad);
    $plan = $municipalidad->plan;

    publicar($municipalidad, $convocatoria)->assertSessionHasErrors('limite');

    $mensaje = session('errors')->first('limite');

    expect($mensaje)->toContain('límite de 1 convocatoria')
        ->not->toContain($plan->nombre)
        ->and(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Borrador);
});

test('las finalizadas, desiertas, canceladas y los borradores no cuentan para el límite', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(1);
    enContextoGlobal(function () use ($municipalidad): void {
        Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]);
        Convocatoria::factory()->cancelada()->create(['tenant_id' => $municipalidad->id]);
        Convocatoria::factory()->publicada()->create(['tenant_id' => $municipalidad->id])->forceFill(['estado' => EstadoConvocatoria::Finalizada])->save();
        Convocatoria::factory()->publicada()->create(['tenant_id' => $municipalidad->id])->forceFill(['estado' => EstadoConvocatoria::Desierta])->save();
    });
    $convocatoria = borradorCompleto($municipalidad);

    publicar($municipalidad, $convocatoria)->assertSessionHasNoErrors();

    expect(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Publicada);
});

test('publicar bloquea la fila de la municipalidad antes de contar; la segunda publicación ve el conteo nuevo', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(1);
    $primera = borradorCompleto($municipalidad);
    $segunda = borradorCompleto($municipalidad);
    $consultas = [];

    DB::listen(function ($consulta) use (&$consultas): void {
        $consultas[] = strtolower($consulta->sql);
    });

    publicar($municipalidad, $primera)->assertSessionHasNoErrors();

    $bloqueo = collect($consultas)->search(fn (string $sql): bool => str_contains($sql, 'from `municipalidades`') && str_contains($sql, 'for update'));
    $conteo = collect($consultas)->search(fn (string $sql): bool => str_contains($sql, 'count(*)') && str_contains($sql, 'from `convocatorias`') && str_contains($sql, '`estado` in'));

    expect($bloqueo)->not->toBeFalse()
        ->and($conteo)->not->toBeFalse()
        ->and($bloqueo)->toBeLessThan($conteo);

    publicar($municipalidad, $segunda)->assertSessionHasErrors('limite');

    expect(convocatoriaFresca($primera)->estado)->toBe(EstadoConvocatoria::Publicada)
        ->and(convocatoriaFresca($segunda)->estado)->toBe(EstadoConvocatoria::Borrador);
});

test('las métricas del Súper Admin y «Mi plan» muestran la misma cifra que limita', function () {
    $municipalidad = municipalidadConLimiteDeConvocatorias(3);
    enContextoGlobal(function () use ($municipalidad): void {
        Convocatoria::factory()->publicada()->create(['tenant_id' => $municipalidad->id]);
        Convocatoria::factory()->enEvaluacion()->create(['tenant_id' => $municipalidad->id]);
        Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]);
        Convocatoria::factory()->cancelada()->create(['tenant_id' => $municipalidad->id]);
    });

    expect(consultarSinAislamiento(fn (): int => app(MetricasDeUso::class)->porMunicipalidad($municipalidad)['convocatorias_activas']))->toBe(2);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->get(route('rrhh.plan.show', $municipalidad))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('uso.convocatorias_activas', 2));

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->get(route('rrhh.convocatorias.index', $municipalidad))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('limite', ['maximo' => 3, 'en_uso' => 2, 'puede_publicar' => true]));
});
