<?php

use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Enums\CargoComite;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\ProcesoSeleccion;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Rojo esperado hasta T480: GuardaDeEvaluacion (R-100, R-101). Las fechas se fijan respecto de
// `SELECT CURRENT_TIMESTAMP(6)`, nunca con travelTo() (Principio II).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    app(MunicipalidadActual::class)->establecer($this->municipalidad);
});

/**
 * Mensaje de la validación que lanza `$guarda` en el campo `plazo`, o `null` si no lanza nada.
 */
function mensajeDeVentana(Closure $guarda): ?string
{
    try {
        app(MunicipalidadActual::class)->establecer(test()->municipalidad);
        $guarda();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors()['plazo'][0] ?? null;
    }

    return null;
}

test('bloquear crea la fila del proceso una sola vez y devuelve siempre la misma', function () {
    $guarda = app(GuardaDeEvaluacion::class);

    $primero = $guarda->bloquear($this->convocatoria);
    $segundo = $guarda->bloquear($this->convocatoria);

    expect($primero)->toBeInstanceOf(ProcesoSeleccion::class)
        ->and($segundo->id)->toBe($primero->id)
        ->and($primero->tenant_id)->toBe($this->municipalidad->id)
        ->and($primero->convocatoria_id)->toBe($this->convocatoria->id)
        ->and(ProcesoSeleccion::query()->count())->toBe(1);
});

test('bloquear toma el candado de procesos_seleccion y nunca el de la convocatoria (Regla 2)', function () {
    $consultas = [];
    DB::listen(function (QueryExecuted $consulta) use (&$consultas): void {
        $consultas[] = $consulta->sql;
    });

    app(GuardaDeEvaluacion::class)->bloquear($this->convocatoria);

    $conCandado = array_values(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'for update')));

    expect($conCandado)->not->toBe([])
        ->and(collect($conCandado)->every(fn (string $sql): bool => str_contains($sql, 'procesos_seleccion')))->toBeTrue()
        ->and(collect($consultas)->contains(fn (string $sql): bool => str_contains($sql, 'from `convocatorias`') && str_contains($sql, 'for update')))->toBeFalse();
});

test('la ventana curricular es [inicio, fin): acepta dentro y rechaza con las fechas en hora de Lima', function () {
    $guarda = app(GuardaDeEvaluacion::class);

    expect(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Curricular)))->toBeNull();

    $fin = horaDeLaBd()->subMicrosecond();
    moverCronograma($this->convocatoria, ['curricular_fin_en' => $fin]);
    $ultimoMinuto = $fin->setTimezone('America/Lima')->subMinute();

    expect(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Curricular)))
        ->toBe('La evaluación curricular terminó a las '.$ultimoMinuto->format('H:i').':59 del '.$ultimoMinuto->format('d/m/Y').'.');
});

test('la ventana curricular rechaza antes de su inicio y antes del cierre de la postulación', function () {
    $guarda = app(GuardaDeEvaluacion::class);
    $inicio = horaDeLaBd()->addMinutes(5);
    moverCronograma($this->convocatoria, ['curricular_inicio_en' => $inicio, 'curricular_fin_en' => $inicio->addHours(2)]);

    expect(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Curricular)))
        ->toBe('La evaluación curricular empieza a las '.$inicio->setTimezone('America/Lima')->format('H:i').' del '.$inicio->setTimezone('America/Lima')->format('d/m/Y').'.');

    moverCronograma($this->convocatoria, [
        'postulacion_cierre_en' => horaDeLaBd()->addHour(),
        'curricular_inicio_en' => horaDeLaBd()->addHour()->addMinute(),
        'curricular_fin_en' => horaDeLaBd()->addHours(2),
    ]);

    expect(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Curricular)))
        ->toBe('La postulación todavía no cerró: la evaluación empieza después del cierre.');
});

test('la ventana de la entrevista es [inicio, fin) y la de los finales empieza con la entrevista', function () {
    $guarda = app(GuardaDeEvaluacion::class);

    expect(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Entrevista)))
        ->toStartWith('La entrevista empieza a las')
        ->and(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Finales)))
        ->toStartWith('La entrevista empieza a las');

    $ahora = horaDeLaBd();
    moverCronograma($this->convocatoria, [
        'curricular_inicio_en' => $ahora->subHours(20),
        'curricular_fin_en' => $ahora->subHours(19),
        'resultados_curriculares_en' => $ahora->subHours(18),
        'reclamos_inicio_en' => $ahora->subHours(18),
        'reclamos_fin_en' => $ahora->subHours(17),
        'absolucion_inicio_en' => $ahora->subHours(16),
        'absolucion_fin_en' => $ahora->subHours(15),
        'entrevista_inicio_en' => $ahora->subHour(),
        'entrevista_fin_en' => $ahora->addHour(),
    ]);

    expect(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Entrevista)))->toBeNull()
        ->and(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Finales)))->toBeNull();

    moverCronograma($this->convocatoria, ['entrevista_fin_en' => horaDeLaBd()->subMicrosecond()]);

    expect(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Entrevista)))->toStartWith('La entrevista terminó a las')
        ->and(mensajeDeVentana(fn () => $guarda->comprobarVentana($this->convocatoria, EtapaDeResultados::Finales)))->toBeNull();
});

test('comprobarComite acepta al miembro vigente, con cualquier rol del personal, y rechaza al resto', function () {
    $guarda = app(GuardaDeEvaluacion::class);
    $presidente = miembroVigenteDelComite($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $vocal = miembroVigenteDelComite($this->convocatoria, Rol::Evaluador, CargoComite::Vocal);
    $reemplazado = miembroVigenteDelComite($this->convocatoria, Rol::Evaluador, CargoComite::Secretario, reemplazado: true);
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad));

    app(MunicipalidadActual::class)->establecer($this->municipalidad);
    $guarda->comprobarComite($presidente, $this->convocatoria);
    $guarda->comprobarComite($vocal, $this->convocatoria);

    foreach ([$reemplazado, $ajeno] as $usuario) {
        expect(fn () => $guarda->comprobarComite($usuario, $this->convocatoria))->toThrow(AuthorizationException::class);
    }
});

test('comprobarComite vuelve a leer la vigencia en la BD: un reemplazo a mitad de sesión ya no deja evaluar', function () {
    $guarda = app(GuardaDeEvaluacion::class);
    $vocal = miembroVigenteDelComite($this->convocatoria);

    app(MunicipalidadActual::class)->establecer($this->municipalidad);
    $guarda->comprobarComite($vocal, $this->convocatoria);

    enContextoGlobal(fn () => Convocatoria::query()->findOrFail($this->convocatoria->id)->miembrosComite()->where('user_id', $vocal->id)->update(['reemplazado_en' => horaDeLaBd()]));

    app(MunicipalidadActual::class)->establecer($this->municipalidad);

    expect(fn () => $guarda->comprobarComite($vocal, $this->convocatoria))->toThrow(AuthorizationException::class);
});
