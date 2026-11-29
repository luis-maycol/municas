<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Enums\TipoEtapaEvaluacion;
use App\Models\Auditoria;
use App\Models\ComiteMiembro;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Prorroga;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Str;

/*
| Todo modelo que use BelongsToTenant debe aparecer aquí (data-model.md §Aislamiento).
| Cada entrada: [clase, crear una fila en una municipalidad, instancia sin guardar y sin tenant_id].
*/
dataset('modelos_con_tenant', [
    'User' => [
        User::class,
        fn (Municipalidad $municipalidad): User => User::factory()->rrhh($municipalidad)->create(),
        fn (): User => User::factory()->make(['rol' => Rol::Rrhh, 'tenant_id' => null]),
    ],
    'Invitacion' => [
        Invitacion::class,
        fn (Municipalidad $municipalidad): Invitacion => Invitacion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Invitacion => Invitacion::factory()->make(['tenant_id' => null]),
    ],
    'Auditoria' => [
        Auditoria::class,
        fn (Municipalidad $municipalidad): Auditoria => Auditoria::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Auditoria => Auditoria::factory()->make(['tenant_id' => null]),
    ],
    // La instancia nueva va retirada (la municipalidad ya tiene su pendiente, una sola por UNIQUE)
    // y reutiliza una cuenta ya creada: crear un RRHH aquí fallaría cerrado sin contexto.
    'SolicitudCambioPlan' => [
        SolicitudCambioPlan::class,
        fn (Municipalidad $municipalidad): SolicitudCambioPlan => SolicitudCambioPlan::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): SolicitudCambioPlan {
            $cuenta = app(MunicipalidadActual::class)->sinAislamiento(fn (): User => User::query()->firstOrFail());

            return SolicitudCambioPlan::factory()->retirada($cuenta)->make(['tenant_id' => null, 'solicitada_por' => $cuenta->id]);
        },
    ],
    'Convocatoria' => [
        Convocatoria::class,
        fn (Municipalidad $municipalidad): Convocatoria => Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Convocatoria => Convocatoria::factory()->make(['tenant_id' => null]),
    ],
    // Los hijos de la convocatoria reutilizan un padre ya creado (el de la primera
    // municipalidad): crearlo aquí fallaría cerrado sin contexto.
    'Puesto' => [
        Puesto::class,
        fn (Municipalidad $municipalidad): Puesto => Puesto::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): Puesto {
            $convocatoria = app(MunicipalidadActual::class)->sinAislamiento(fn (): Convocatoria => Convocatoria::query()->orderBy('id')->firstOrFail());

            return Puesto::factory()->make(['tenant_id' => null, 'convocatoria_id' => $convocatoria->id]);
        },
    ],
    'Requisito' => [
        Requisito::class,
        fn (Municipalidad $municipalidad): Requisito => Requisito::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): Requisito {
            $puesto = app(MunicipalidadActual::class)->sinAislamiento(fn (): Puesto => Puesto::query()->orderBy('id')->firstOrFail());

            return Requisito::factory()->make(['tenant_id' => null, 'puesto_id' => $puesto->id]);
        },
    ],
    // La nueva es la entrevista: la curricular de esa convocatoria ya existe (UNIQUE por tipo).
    'EtapaEvaluacion' => [
        EtapaEvaluacion::class,
        fn (Municipalidad $municipalidad): EtapaEvaluacion => EtapaEvaluacion::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): EtapaEvaluacion {
            $convocatoria = primeraConvocatoriaDelDataset();

            return EtapaEvaluacion::factory()->make(['tenant_id' => null, 'convocatoria_id' => $convocatoria->id, 'tipo' => TipoEtapaEvaluacion::Entrevista]);
        },
    ],
    // El nuevo miembro es vocal y otra persona: el presidente de esa convocatoria ya existe.
    'ComiteMiembro' => [
        ComiteMiembro::class,
        fn (Municipalidad $municipalidad): ComiteMiembro => ComiteMiembro::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): ComiteMiembro {
            $convocatoria = primeraConvocatoriaDelDataset();
            $evaluador = app(MunicipalidadActual::class)->sinAislamiento(fn (): User => User::factory()->create([
                'rol' => Rol::Evaluador,
                'tenant_id' => $convocatoria->tenant_id,
            ]));

            return ComiteMiembro::factory()->make([
                'tenant_id' => null,
                'convocatoria_id' => $convocatoria->id,
                'user_id' => $evaluador->id,
                'cargo' => CargoComite::Vocal,
            ]);
        },
    ],
    'DocumentoConvocatoria' => [
        DocumentoConvocatoria::class,
        fn (Municipalidad $municipalidad): DocumentoConvocatoria => DocumentoConvocatoria::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): DocumentoConvocatoria {
            $convocatoria = primeraConvocatoriaDelDataset();
            $cuenta = app(MunicipalidadActual::class)->sinAislamiento(fn (): User => User::query()->orderBy('id')->firstOrFail());

            return DocumentoConvocatoria::factory()->make([
                'tenant_id' => null,
                'convocatoria_id' => $convocatoria->id,
                'subido_por' => $cuenta->id,
                'clave' => "tenants/{$convocatoria->tenant_id}/convocatorias/{$convocatoria->id}/".Str::uuid().'.pdf',
            ]);
        },
    ],
    'Comunicado' => [
        Comunicado::class,
        fn (Municipalidad $municipalidad): Comunicado => Comunicado::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): Comunicado {
            $convocatoria = primeraConvocatoriaDelDataset();
            $cuenta = app(MunicipalidadActual::class)->sinAislamiento(fn (): User => User::query()->orderBy('id')->firstOrFail());

            return Comunicado::factory()->make(['tenant_id' => null, 'convocatoria_id' => $convocatoria->id, 'publicado_por' => $cuenta->id]);
        },
    ],
    // La nueva reutiliza la convocatoria, el sustento, el comunicado y la cuenta de la primera:
    // crearlos aquí fallaría cerrado sin contexto.
    'Prorroga' => [
        Prorroga::class,
        fn (Municipalidad $municipalidad): Prorroga => Prorroga::factory()->create(['tenant_id' => $municipalidad->id]),
        function (): Prorroga {
            $anterior = app(MunicipalidadActual::class)->sinAislamiento(fn (): Prorroga => Prorroga::query()->orderBy('id')->firstOrFail());

            return Prorroga::factory()->make([
                'tenant_id' => null,
                'convocatoria_id' => $anterior->convocatoria_id,
                'documento_id' => $anterior->documento_id,
                'comunicado_id' => $anterior->comunicado_id,
                'registrada_por' => $anterior->registrada_por,
            ]);
        },
    ],
]);

/**
 * Convocatoria de la primera municipalidad del dataset (la que se creó primero): los hijos
 * nuevos la reutilizan, porque crearla fallaría cerrado sin contexto.
 */
function primeraConvocatoriaDelDataset(): Convocatoria
{
    return app(MunicipalidadActual::class)->sinAislamiento(fn (): Convocatoria => Convocatoria::query()->orderBy('id')->firstOrFail());
}
