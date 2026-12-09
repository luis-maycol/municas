<?php

use App\Models\Aceptacion;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Models\Sustento;
use App\Models\VersionPostulacion;
use App\Services\MunicipalidadActual;
use Carbon\CarbonImmutable;
use Database\Factories\SustentoFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// T455: municas:suprimir-postulaciones (FR-040, R-98). El plazo se fija respecto de la hora de
// la BD, nunca con travelTo() (Principio II).

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaAbierta($this->municipalidad);
    $this->postulante = crearPostulante(datos: ['dni' => '45678912', 'nombres' => 'Ana Quispe Huamán']);

    $borrador = borradorCompletoDe($this->postulante, puestoDe($this->convocatoria));

    foreach (consultarSinAislamiento(fn () => Sustento::query()->where('postulacion_id', $borrador->id)->get()) as $sustento) {
        Storage::disk('archivos')->put($sustento->clave, SustentoFactory::CONTENIDO);
    }

    enviarPostulacion($this->postulante, $this->convocatoria, $borrador->revision)->assertSessionHasNoErrors();
    auth()->logout();
    app(MunicipalidadActual::class)->limpiar();

    $this->postulacion = postulacionDe($this->postulante, $this->convocatoria);
});

function anonimizarCuenta(Postulante $postulante): void
{
    enContextoGlobal(fn () => $postulante->forceFill([
        'dni' => null,
        'nombres' => null,
        'celular' => null,
        'anonimizado_en' => horaDeLaBd(),
    ])->save());
}

function cerradaDesde(Convocatoria $convocatoria, CarbonImmutable $cierre): void
{
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update([
        'postulacion_inicio_en' => $cierre->subDay(),
        'postulacion_cierre_en' => $cierre,
    ]));
}

function plazoVencido(Convocatoria $convocatoria): void
{
    cerradaDesde($convocatoria, horaDeLaBd()->subYears((int) config('municas.postulaciones_retencion_anios'))->subDay());
}

function suprimir(): string
{
    expect(Artisan::call('municas:suprimir-postulaciones'))->toBe(0);

    return Artisan::output();
}

/**
 * Todo lo que guarda la postulación, tal como está en la BD.
 *
 * @return array{postulacion: Postulacion, version: VersionPostulacion, sustentos: list<Sustento>, aceptaciones: list<Aceptacion>}
 */
function fotoDe(Postulacion $postulacion): array
{
    return consultarSinAislamiento(fn (): array => [
        'postulacion' => Postulacion::query()->findOrFail($postulacion->id),
        'version' => VersionPostulacion::query()->where('postulacion_id', $postulacion->id)->firstOrFail(),
        'sustentos' => Sustento::query()->where('postulacion_id', $postulacion->id)->orderBy('id')->get()->all(),
        'aceptaciones' => Aceptacion::query()->where('postulante_id', $postulacion->postulante_id)->orderBy('id')->get()->all(),
    ]);
}

test('el plazo de retención provisional es de 5 años', function () {
    expect(config('municas.postulaciones_retencion_anios'))->toBe(5);
});

test('cumplido el plazo, suprime el contenido personal, los sustentos y la constancia', function () {
    consultarSinAislamiento(fn () => VersionPostulacion::query()->where('postulacion_id', $this->postulacion->id)->update(['bonificacion_discapacidad' => true]));
    $antes = fotoDe($this->postulacion);
    $archivos = [...array_column($antes['sustentos'], 'clave'), $antes['version']->constancia_clave];
    anonimizarCuenta($this->postulante);
    plazoVencido($this->convocatoria);

    expect($antes['version']->constancia_clave)->not->toBeNull()
        ->and(suprimir())->toContain('1 postulación');

    $despues = fotoDe($this->postulacion);

    expect(array_keys($despues['version']->contenido))->toEqualCanonicalizing(['esquema', 'postulacion', 'municipalidad', 'convocatoria', 'puesto'])
        ->and(json_encode($despues['version']->contenido))->not->toContain('45678912')->not->toContain('Quispe')
        ->and($despues['version'])
        ->ip->toBe('')
        ->bonificacion_discapacidad->toBeFalse()
        ->bonificacion_ffaa->toBeFalse()
        ->constancia_clave->toBeNull()
        ->constancia_bytes->toBeNull()
        ->numero->toBe($antes['version']->numero)
        ->huella_expediente->toBe($antes['version']->huella_expediente)
        ->sello->toBe($antes['version']->sello)
        ->and($despues['postulacion'])
        ->codigo->toBe($antes['postulacion']->codigo)
        ->estado->toBe($antes['postulacion']->estado)
        ->datos_suprimidos_en->not->toBeNull()
        ->borrador->toEqual(['respuestas' => [], 'bonificaciones' => [], 'declaraciones' => []])
        ->and(collect($despues['sustentos'])->every(fn (Sustento $sustento): bool => $sustento->borrado_en !== null && $sustento->nombre === 'Documento eliminado'))->toBeTrue()
        ->and(array_unique(array_column($despues['aceptaciones'], 'ip')))->toBe([''])
        ->and(auditoriasDe('postulacion.datos_suprimidos'))->toHaveCount(1);
    Storage::disk('archivos')->assertMissing($archivos);
});

test('antes de cumplir el plazo no toca nada', function () {
    anonimizarCuenta($this->postulante);
    cerradaDesde($this->convocatoria, horaDeLaBd()->subYears((int) config('municas.postulaciones_retencion_anios'))->addDay());
    $antes = fotoDe($this->postulacion);

    suprimir();

    expect(fotoDe($this->postulacion)['version']->contenido)->toEqual($antes['version']->contenido)
        ->and(fotoDe($this->postulacion)['postulacion']->datos_suprimidos_en)->toBeNull();
    Storage::disk('archivos')->assertExists(array_column($antes['sustentos'], 'clave'));
});

test('las postulaciones de una cuenta que no se eliminó no se suprimen', function () {
    plazoVencido($this->convocatoria);

    expect(suprimir())->toContain('0 postulaciones')
        ->and(fotoDe($this->postulacion)['postulacion']->datos_suprimidos_en)->toBeNull();
});

test('el plazo sale de la configuración', function () {
    config()->set('municas.postulaciones_retencion_anios', 1);
    anonimizarCuenta($this->postulante);
    cerradaDesde($this->convocatoria, horaDeLaBd()->subYear()->subDay());

    expect(suprimir())->toContain('1 postulación');
});

test('una segunda corrida no cambia nada', function () {
    anonimizarCuenta($this->postulante);
    plazoVencido($this->convocatoria);
    suprimir();
    $primera = fotoDe($this->postulacion)['postulacion']->datos_suprimidos_en;

    expect(suprimir())->toContain('0 postulaciones')
        ->and(fotoDe($this->postulacion)['postulacion']->datos_suprimidos_en)->toEqual($primera)
        ->and(auditoriasDe('postulacion.datos_suprimidos'))->toHaveCount(1);
});

test('la verificación pública sigue dando el mismo código, versión, puesto y estado', function () {
    $url = route('portal.constancias.show', [$this->municipalidad->slug, $this->postulacion->codigo]);
    $props = fn (): array => propsDeInertia($this->get($url)->assertOk());
    $antes = $props();
    anonimizarCuenta($this->postulante);
    plazoVencido($this->convocatoria);
    suprimir();
    app(MunicipalidadActual::class)->limpiar();

    $despues = $props();

    expect($despues['integridad'])->toBeTrue();

    foreach (['codigo', 'puesto', 'convocatoria', 'versiones'] as $clave) {
        expect($despues[$clave])->toEqual($antes[$clave]);
    }
});

test('tras la supresión la verificación sigue detectando un sello alterado', function () {
    anonimizarCuenta($this->postulante);
    plazoVencido($this->convocatoria);
    suprimir();
    consultarSinAislamiento(fn () => VersionPostulacion::query()->where('postulacion_id', $this->postulacion->id)->update(['sello' => str_repeat('0', 64)]));
    app(MunicipalidadActual::class)->limpiar();

    $this->get(route('portal.constancias.show', [$this->municipalidad->slug, $this->postulacion->codigo]))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('integridad', false));
});

test('selección ve que los datos se eliminaron', function () {
    $rrhh = rrhhDeConvocatorias($this->municipalidad);
    anonimizarCuenta($this->postulante);
    plazoVencido($this->convocatoria);
    suprimir();
    app(MunicipalidadActual::class)->limpiar();

    $this->actingAs($rrhh)
        ->get(route('seleccion.postulaciones.show', [$this->municipalidad->slug, $this->convocatoria->id, $this->postulacion->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('expediente.datos_suprimidos', true)
            ->where('expediente.identidad.nombres', 'Datos eliminados')
            ->where('expediente.requisitos', []));
});

test('se ejecuta cada día', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn ($evento): bool => str_contains((string) $evento->command, 'municas:suprimir-postulaciones'));

    expect($evento?->expression)->toBe('15 4 * * *')
        ->and($evento?->timezone)->toBe('America/Lima');
});

test('suprime los nombres y el detalle de lo publicado y el texto de los reclamos, conservando código y puntajes', function () {
    $publicacion = enContextoGlobal(fn () => Publicacion::factory()->de($this->convocatoria)->conPlazo(horaDeLaBd()->subHour(), horaDeLaBd()->addHour())->create());
    $resultado = enContextoGlobal(fn () => ResultadoPublicado::factory()->de($publicacion, $this->postulacion)->create(['nombres' => 'Ana Quispe Huamán', 'detalle' => ['curricular' => 'Cumple']]));
    $reclamo = crearReclamoDe($this->postulante, $publicacion, ['texto' => 'Mi título figura como no válido.'], 'infundado');
    $segunda = enContextoGlobal(fn () => Publicacion::factory()->de($this->convocatoria)->conPlazo(horaDeLaBd()->subHour(), horaDeLaBd()->addHour())->create([
        'numero' => 2,
        'acta_id' => Acta::factory()->de($this->convocatoria)->create(['numero' => 2])->id,
    ]));
    $pendiente = crearReclamoDe($this->postulante, $segunda, ['texto' => 'Otro reclamo.'], null);

    anonimizarCuenta($this->postulante);
    plazoVencido($this->convocatoria);
    suprimir();

    $resultado = consultarSinAislamiento(fn () => ResultadoPublicado::query()->findOrFail($resultado->id));
    $reclamo = consultarSinAislamiento(fn () => Reclamo::query()->findOrFail($reclamo->id));
    $pendiente = consultarSinAislamiento(fn () => Reclamo::query()->findOrFail($pendiente->id));

    expect($resultado->nombres)->toBeNull()
        ->and($resultado->detalle)->toBeNull()
        ->and($resultado->codigo)->toBe($this->postulacion->codigo)
        ->and($resultado->resultado)->toBe('apta')
        ->and($reclamo->texto)->toBeNull()
        ->and($reclamo->respuesta)->toBe('')
        ->and($reclamo->estado->value)->toBe('infundado')
        ->and($pendiente->texto)->toBeNull()
        ->and($pendiente->respuesta)->toBeNull()
        ->and($pendiente->estado->value)->toBe('presentado');
});
