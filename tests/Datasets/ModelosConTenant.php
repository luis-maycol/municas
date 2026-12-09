<?php

use App\Enums\CargoComite;
use App\Enums\ClaveTextoLegal;
use App\Enums\Rol;
use App\Enums\TipoAviso;
use App\Enums\TipoEtapaEvaluacion;
use App\Models\Aceptacion;
use App\Models\Acta;
use App\Models\Auditoria;
use App\Models\AvisoEnviado;
use App\Models\ComiteMiembro;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Evaluacion;
use App\Models\Invitacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\ProcesoSeleccion;
use App\Models\Prorroga;
use App\Models\Publicacion;
use App\Models\Puesto;
use App\Models\Reclamo;
use App\Models\Requisito;
use App\Models\ResultadoPublicado;
use App\Models\SolicitudCambioPlan;
use App\Models\Sustento;
use App\Models\User;
use App\Models\VersionPostulacion;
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
    // Feature 005 (R-96). La nueva reutiliza la convocatoria y el puesto de la primera, con el
    // postulante de la segunda (cuenta global; UNIQUE por convocatoria y postulante): crear una
    // cuenta aquí, con una municipalidad fijada, la dejaría en esa municipalidad.
    'Postulacion' => [
        Postulacion::class,
        fn (Municipalidad $municipalidad): Postulacion => Postulacion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Postulacion => app(MunicipalidadActual::class)->sinAislamiento(function (): Postulacion {
            $anterior = Postulacion::query()->orderBy('id')->firstOrFail();

            return Postulacion::factory()->make([
                'tenant_id' => null,
                'convocatoria_id' => $anterior->convocatoria_id,
                'puesto_id' => $anterior->puesto_id,
                'postulante_id' => Postulante::query()->whereKeyNot($anterior->postulante_id)->orderByDesc('id')->value('id'),
            ]);
        }),
    ],
    // La nueva es la versión 2 de la postulación de la primera.
    'VersionPostulacion' => [
        VersionPostulacion::class,
        fn (Municipalidad $municipalidad): VersionPostulacion => VersionPostulacion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): VersionPostulacion => app(MunicipalidadActual::class)->sinAislamiento(function (): VersionPostulacion {
            $anterior = VersionPostulacion::query()->orderBy('id')->firstOrFail();

            return VersionPostulacion::factory()->make([
                'tenant_id' => null,
                'postulacion_id' => $anterior->postulacion_id,
                'numero' => 2,
                'revision' => 2,
            ]);
        }),
    ],
    'Sustento' => [
        Sustento::class,
        fn (Municipalidad $municipalidad): Sustento => Sustento::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Sustento => app(MunicipalidadActual::class)->sinAislamiento(function (): Sustento {
            $anterior = Sustento::query()->with('postulacion')->orderBy('id')->firstOrFail();

            return Sustento::factory()->make([
                'tenant_id' => null,
                'postulacion_id' => $anterior->postulacion_id,
                'requisito_id' => $anterior->requisito_id,
                'clave' => "tenants/{$anterior->tenant_id}/convocatorias/{$anterior->postulacion->convocatoria_id}/".Str::uuid().'.pdf',
            ]);
        }),
    ],
    // La nueva acepta otra declaración en la misma versión (UNIQUE por versión, tipo y texto).
    'Aceptacion' => [
        Aceptacion::class,
        fn (Municipalidad $municipalidad): Aceptacion => Aceptacion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Aceptacion => app(MunicipalidadActual::class)->sinAislamiento(function (): Aceptacion {
            $anterior = Aceptacion::query()->orderBy('id')->firstOrFail();

            return Aceptacion::factory()->texto(ClaveTextoLegal::DjNepotismo)->make([
                'tenant_id' => null,
                'version_postulacion_id' => $anterior->version_postulacion_id,
                'postulante_id' => $anterior->postulante_id,
                'sha256_contenido' => str_repeat('a', 64),
                'aceptada_en' => $anterior->aceptada_en,
            ]);
        }),
    ],
    // Feature 006 (R-115). Cada nueva reutiliza al padre de la primera (crearlo aquí fallaría
    // cerrado sin contexto) y varía lo que el UNIQUE obliga a variar; la del proceso usa otra
    // convocatoria de esa municipalidad.
    'ProcesoSeleccion' => [
        ProcesoSeleccion::class,
        fn (Municipalidad $municipalidad): ProcesoSeleccion => ProcesoSeleccion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): ProcesoSeleccion => app(MunicipalidadActual::class)->sinAislamiento(fn (): ProcesoSeleccion => ProcesoSeleccion::factory()->make([
            'tenant_id' => null,
            'convocatoria_id' => Convocatoria::factory()->create(['tenant_id' => primeraConvocatoriaDelDataset()->tenant_id])->id,
        ])),
    ],
    // La nueva es la evaluación de otra postulación de la primera convocatoria (UNIQUE por postulación).
    'Evaluacion' => [
        Evaluacion::class,
        fn (Municipalidad $municipalidad): Evaluacion => Evaluacion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Evaluacion => app(MunicipalidadActual::class)->sinAislamiento(function (): Evaluacion {
            $anterior = Evaluacion::query()->orderBy('id')->firstOrFail();
            $otra = Postulacion::query()->whereKeyNot($anterior->postulacion_id)->where('convocatoria_id', $anterior->convocatoria_id)->first()
                ?? Postulacion::factory()->de($anterior->puesto)->enviada()->create(['postulante_id' => Postulante::query()->whereKeyNot($anterior->postulacion->postulante_id)->orderByDesc('id')->value('id')]);

            return Evaluacion::factory()->make([
                'tenant_id' => null,
                'convocatoria_id' => $anterior->convocatoria_id,
                'postulacion_id' => $otra->id,
                'version_postulacion_id' => $anterior->version_postulacion_id,
                'puesto_id' => $anterior->puesto_id,
            ]);
        }),
    ],
    // La nueva marca otro requisito de la misma evaluación (UNIQUE por evaluación y requisito).
    'MarcaRequisito' => [
        MarcaRequisito::class,
        fn (Municipalidad $municipalidad): MarcaRequisito => MarcaRequisito::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): MarcaRequisito => app(MunicipalidadActual::class)->sinAislamiento(function (): MarcaRequisito {
            $anterior = MarcaRequisito::query()->with('evaluacion')->orderBy('id')->firstOrFail();
            $requisito = Requisito::factory()->create(['tenant_id' => $anterior->tenant_id, 'puesto_id' => $anterior->evaluacion->puesto_id]);

            return MarcaRequisito::factory()->make([
                'tenant_id' => null,
                'evaluacion_id' => $anterior->evaluacion_id,
                'requisito_id' => $requisito->id,
                'marcado_por' => $anterior->marcado_por,
            ]);
        }),
    ],
    // La nueva es la acta número 2 de la etapa de la primera.
    'Acta' => [
        Acta::class,
        fn (Municipalidad $municipalidad): Acta => Acta::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Acta => app(MunicipalidadActual::class)->sinAislamiento(function (): Acta {
            $anterior = Acta::query()->orderBy('id')->firstOrFail();

            return Acta::factory()->make(['tenant_id' => null, 'convocatoria_id' => $anterior->convocatoria_id, 'numero' => 2, 'generada_por' => $anterior->generada_por]);
        }),
    ],
    // La nueva publica un acta número 2 de la primera convocatoria como la publicación número 2.
    'Publicacion' => [
        Publicacion::class,
        fn (Municipalidad $municipalidad): Publicacion => Publicacion::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Publicacion => app(MunicipalidadActual::class)->sinAislamiento(function (): Publicacion {
            $anterior = Publicacion::query()->orderBy('id')->firstOrFail();
            $acta = Acta::factory()->create(['tenant_id' => $anterior->tenant_id, 'convocatoria_id' => $anterior->convocatoria_id, 'numero' => 2, 'generada_por' => $anterior->publicada_por]);

            return Publicacion::factory()->make([
                'tenant_id' => null,
                'convocatoria_id' => $anterior->convocatoria_id,
                'numero' => 2,
                'acta_id' => $acta->id,
                'publicada_por' => $anterior->publicada_por,
            ]);
        }),
    ],
    // La nueva es el resultado de otra postulación de la misma publicación.
    'ResultadoPublicado' => [
        ResultadoPublicado::class,
        fn (Municipalidad $municipalidad): ResultadoPublicado => ResultadoPublicado::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): ResultadoPublicado => app(MunicipalidadActual::class)->sinAislamiento(function (): ResultadoPublicado {
            $anterior = ResultadoPublicado::query()->with('postulacion')->orderBy('id')->firstOrFail();
            $otra = Postulacion::factory()->de($anterior->puesto)->enviada()->create(['postulante_id' => Postulante::query()->whereKeyNot($anterior->postulacion->postulante_id)->orderByDesc('id')->value('id')]);

            return ResultadoPublicado::factory()->make([
                'tenant_id' => null,
                'publicacion_id' => $anterior->publicacion_id,
                'postulacion_id' => $otra->id,
                'puesto_id' => $anterior->puesto_id,
                'codigo' => $otra->codigo,
            ]);
        }),
    ],
    // La nueva es el reclamo de otra postulación sobre la misma publicación.
    'Reclamo' => [
        Reclamo::class,
        fn (Municipalidad $municipalidad): Reclamo => Reclamo::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): Reclamo => app(MunicipalidadActual::class)->sinAislamiento(function (): Reclamo {
            $anterior = Reclamo::query()->with('postulacion')->orderBy('id')->firstOrFail();
            $otra = Postulacion::factory()->de($anterior->postulacion->puesto)->enviada()->create(['postulante_id' => Postulante::query()->whereKeyNot($anterior->postulacion->postulante_id)->orderByDesc('id')->value('id')]);

            return Reclamo::factory()->make([
                'tenant_id' => null,
                'convocatoria_id' => $anterior->convocatoria_id,
                'publicacion_id' => $anterior->publicacion_id,
                'postulacion_id' => $otra->id,
            ]);
        }),
    ],
    // Feature 007 (R-119). La nueva es otro tipo de aviso de la misma postulación (UNIQUE por
    // postulación, tipo y referencia).
    'AvisoEnviado' => [
        AvisoEnviado::class,
        fn (Municipalidad $municipalidad): AvisoEnviado => AvisoEnviado::factory()->create(['tenant_id' => $municipalidad->id]),
        fn (): AvisoEnviado => app(MunicipalidadActual::class)->sinAislamiento(function (): AvisoEnviado {
            $anterior = AvisoEnviado::query()->orderBy('id')->firstOrFail();

            return AvisoEnviado::factory()->make([
                'tenant_id' => null,
                'postulacion_id' => $anterior->postulacion_id,
                'tipo' => TipoAviso::ConvocatoriaConcluida,
                'referencia' => $anterior->postulacion->convocatoria_id,
            ]);
        }),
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
