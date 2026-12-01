<?php

use App\Actions\Postulaciones\GuardarBorrador;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\DB;

// Rojo esperado hasta T409 (R-84, R-85). Sin la transacción de RefreshDatabase: otra conexión
// retiene un candado exclusivo sobre la fila de la convocatoria (como una prórroga en curso) y
// guardar el borrador debe terminar sin esperarlo. La espera máxima se baja a 2 s: si la
// edición pidiera un candado sobre la convocatoria, fallaría por tiempo en lugar de colgarse.
// El caso del retiro se agrega con T422 (RetirarPostulacion todavía no existe).

test('con otra conexión reteniendo la convocatoria, guardar el borrador termina sin esperarla', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $puesto = puestoDe($convocatoria);
    $postulante = crearPostulante();
    $postulacion = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de($puesto)->create(['postulante_id' => $postulante->id])->refresh());
    $requisito = enContextoGlobal(fn (): Requisito => $puesto->requisitos()->firstOrFail());

    config(['database.connections.candado' => config('database.connections.'.config('database.default'))]);
    $candado = DB::connection('candado');
    $candado->beginTransaction();
    $candado->select('SELECT id FROM convocatorias WHERE id = ? FOR UPDATE', [$convocatoria->id]);

    try {
        DB::statement('SET SESSION innodb_lock_wait_timeout = 2');
        app(MunicipalidadActual::class)->establecer($municipalidad);
        $this->actingAs($postulante->user);

        $guardada = app(GuardarBorrador::class)->respuesta($postulacion, $requisito, 0, 'Cumplo el requisito.', [], []);
    } finally {
        $candado->rollBack();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
    }

    expect($guardada->revision)->toBe(1);
});
