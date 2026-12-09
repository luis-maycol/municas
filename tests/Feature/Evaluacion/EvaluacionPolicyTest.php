<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Gate;

// Rojo esperado hasta T479: EvaluacionPolicy (FR-001, FR-037, R-112). Las habilidades reciben la
// convocatoria (o el reclamo) tras la clase `Evaluacion`, como en `Gate::allows('evaluar', [Evaluacion::class, $convocatoria])`.

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->presidente = miembroVigenteDelComite($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroVigenteDelComite($this->convocatoria, Rol::Evaluador, CargoComite::Vocal);
    $this->reemplazado = miembroVigenteDelComite($this->convocatoria, Rol::Evaluador, CargoComite::Secretario, reemplazado: true);
    $this->ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad));
    $this->rrhh = crearUsuarioGlobal(User::factory()->rrhh($this->municipalidad));
    $this->otraMunicipalidad = Municipalidad::factory()->create();
    $this->rrhhDeOtra = crearUsuarioGlobal(User::factory()->rrhh($this->otraMunicipalidad));
    $this->postulante = crearPostulante()->user;
    $this->superAdmin = superAdminConDobleFactor();
});

/**
 * Pregunta a la Policy como lo hace una petición de la municipalidad.
 */
function permite(User $usuario, string $habilidad, mixed $sujeto): bool
{
    $municipalidad = $sujeto instanceof Convocatoria
        ? $sujeto->municipalidad()->firstOrFail()
        : consultarSinAislamiento(fn () => $sujeto->municipalidad()->firstOrFail());
    app(MunicipalidadActual::class)->establecer($municipalidad);

    return Gate::forUser($usuario)->allows($habilidad, [Evaluacion::class, $sujeto]);
}

test('evaluar: solo los miembros vigentes del comité, con cualquier rol del personal', function () {
    expect(permite($this->presidente, 'evaluar', $this->convocatoria))->toBeTrue()
        ->and(permite($this->vocal, 'evaluar', $this->convocatoria))->toBeTrue()
        ->and(permite($this->reemplazado, 'evaluar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->ajeno, 'evaluar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->rrhh, 'evaluar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->postulante, 'evaluar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->superAdmin, 'evaluar', $this->convocatoria))->toBeFalse();
});

test('un miembro de otra municipalidad no pasa aunque tenga el rol (se vuelve a comparar tenant_id)', function () {
    expect(permite($this->rrhhDeOtra, 'evaluar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->rrhhDeOtra, 'verAvance', $this->convocatoria))->toBeFalse()
        ->and(permite($this->rrhhDeOtra, 'gestionar', $this->convocatoria))->toBeFalse();
});

test('gestionar (actas, publicación, conclusión y desierta): solo RRHH, aunque no sea del comité', function () {
    expect(permite($this->rrhh, 'gestionar', $this->convocatoria))->toBeTrue()
        ->and(permite($this->presidente, 'gestionar', $this->convocatoria))->toBeTrue()
        ->and(permite($this->vocal, 'gestionar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->ajeno, 'gestionar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->postulante, 'gestionar', $this->convocatoria))->toBeFalse()
        ->and(permite($this->superAdmin, 'gestionar', $this->convocatoria))->toBeFalse();
});

test('verAvance: RRHH o el comité vigente, y solo con el cierre ya pasado', function () {
    expect(permite($this->rrhh, 'verAvance', $this->convocatoria))->toBeTrue()
        ->and(permite($this->vocal, 'verAvance', $this->convocatoria))->toBeTrue()
        ->and(permite($this->reemplazado, 'verAvance', $this->convocatoria))->toBeFalse()
        ->and(permite($this->ajeno, 'verAvance', $this->convocatoria))->toBeFalse()
        ->and(permite($this->postulante, 'verAvance', $this->convocatoria))->toBeFalse();
});

test('antes del cierre, según la BD, nadie ve el avance ni evalúa', function () {
    $cierre = horaDeLaBd()->addMinute();
    moverCronograma($this->convocatoria, ['postulacion_cierre_en' => $cierre, 'curricular_inicio_en' => $cierre->addMinute()]);

    expect(permite($this->rrhh, 'verAvance', $this->convocatoria))->toBeFalse()
        ->and(permite($this->vocal, 'verAvance', $this->convocatoria))->toBeFalse()
        ->and(permite($this->vocal, 'evaluar', $this->convocatoria))->toBeFalse();
});

test('el cierre exacto ya cuenta como pasado: el intervalo es [inicio, cierre)', function () {
    $cierre = horaDeLaBd()->subMicrosecond();
    moverCronograma($this->convocatoria, ['postulacion_cierre_en' => $cierre, 'curricular_inicio_en' => $cierre]);

    expect(permite($this->vocal, 'evaluar', $this->convocatoria))->toBeTrue();
});

test('resolverReclamo: igual que evaluar, sobre la convocatoria del reclamo', function () {
    $reclamo = enContextoGlobal(fn (): Reclamo => Reclamo::factory()->deConvocatoria($this->convocatoria)->create());

    expect(permite($this->presidente, 'resolverReclamo', $reclamo))->toBeTrue()
        ->and(permite($this->vocal, 'resolverReclamo', $reclamo))->toBeTrue()
        ->and(permite($this->reemplazado, 'resolverReclamo', $reclamo))->toBeFalse()
        ->and(permite($this->rrhh, 'resolverReclamo', $reclamo))->toBeFalse()
        ->and(permite($this->rrhhDeOtra, 'resolverReclamo', $reclamo))->toBeFalse()
        ->and(permite($this->postulante, 'resolverReclamo', $reclamo))->toBeFalse();
});

test('la vigencia se decide en la BD al preguntar: un reemplazo posterior quita el permiso', function () {
    expect(permite($this->vocal, 'evaluar', $this->convocatoria))->toBeTrue();

    enContextoGlobal(fn () => $this->convocatoria->miembrosComite()->where('user_id', $this->vocal->id)->update(['reemplazado_en' => horaDeLaBd()]));

    expect(permite($this->vocal, 'evaluar', $this->convocatoria))->toBeFalse();
});
