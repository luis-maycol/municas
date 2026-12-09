<?php

use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoEntrevista;
use App\Enums\EtapaDeResultados;
use App\Enums\GrupoRequisito;
use App\Enums\PeriodoContratado;
use App\Enums\Rol;
use App\Enums\TipoDocumento;
use App\Enums\TipoEtapaEvaluacion;
use App\Models\Acta;
use App\Models\Auditoria;
use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Publicacion;
use App\Models\Puesto;
use App\Models\Reclamo;
use App\Models\Requisito;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Models\VersionPostulacion;
use App\Services\AceptacionDeclarada;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Arch', 'Unit');

/*
| Las pruebas de migraciones hacen rollback y vuelven a migrar: en MySQL cada cambio de
| esquema confirma la transacción, así que RefreshDatabase no podría deshacerlo.
*/
pest()->extend(TestCase::class)
    ->use(DatabaseMigrations::class)
    ->in('Migraciones');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Crea una cuenta global (postulante por defecto, o super_admin con su estado) dentro de un
 * contexto global declarado: sin municipalidad actual, BelongsToTenant falla cerrado (R-03).
 * Se recarga desde la BD para tener todas las columnas, como el usuario que lee `usuario.activo`.
 */
function crearUsuarioGlobal(?UserFactory $factory = null): User
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): User => ($factory ?? User::factory())->create()->refresh(),
    );
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeAltaDeMunicipalidad(array $cambios = []): array
{
    $modelo = Municipalidad::factory()->make();

    return [
        'razon_social' => 'Municipalidad Provincial de Huamanga',
        'ruc' => $modelo->ruc,
        'ubigeo' => '050101',
        'tipo' => 'provincial',
        'slug' => 'huamanga',
        'plan_id' => Plan::factory()->create()->id,
        'periodo' => 'anual',
        'admin_nombre' => 'Rosa Huaman',
        'admin_email' => 'rosa.huaman@muni-huamanga.pe',
        ...$cambios,
    ];
}

/**
 * Soles con dos decimales, como los escribe el Súper Admin («1680.50»), a partir de céntimos.
 */
function solesDe(int $centimos): string
{
    return intdiv($centimos, 100).'.'.str_pad((string) ($centimos % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Campos de la 002 del formulario de planes: sin plan, los del Provincial de la carga inicial;
 * con plan, sus valores actuales y su `version`, para que el diff auditado no crezca.
 *
 * @return array{descripcion: string, precio_mensual: string, precio_trimestral: string, precio_anual: string, version?: int}
 */
function camposNuevosDePlan(?Plan $plan = null): array
{
    if ($plan === null) {
        return [
            'descripcion' => 'Provinciales y distritales grandes.',
            'precio_mensual' => '1190',
            'precio_trimestral' => '3390',
            'precio_anual' => '11900',
        ];
    }

    $plan->refresh();

    return [
        'descripcion' => $plan->descripcion,
        'precio_mensual' => solesDe($plan->precio_mensual_centimos),
        'precio_trimestral' => solesDe($plan->precio_trimestral_centimos),
        'precio_anual' => solesDe($plan->precio_anual_centimos),
        'version' => $plan->version,
    ];
}

/**
 * Ordena las claves de forma recursiva: la columna JSON de MySQL no conserva el orden de las
 * claves, así que `detalle` se compara con `toBe` (estricto) tras ordenar ambos lados.
 *
 * @param  array<array-key, mixed>|null  $valor
 * @return array<array-key, mixed>|null
 */
function conClavesOrdenadas(?array $valor): ?array
{
    if ($valor === null) {
        return null;
    }

    ksort($valor);

    return array_map(fn (mixed $elemento): mixed => is_array($elemento) ? conClavesOrdenadas($elemento) : $elemento, $valor);
}

function superAdminConDobleFactor(): User
{
    return crearUsuarioGlobal(User::factory()->superAdmin()->conDobleFactor());
}

/**
 * Consulta sin aislamiento como al terminar una petición: el servicio `scoped`
 * MunicipalidadActual puede conservar el tenant que fijó la última petición de la prueba.
 *
 * @template TResultado
 *
 * @param  Closure(): TResultado  $consulta
 * @return TResultado
 */
function consultarSinAislamiento(Closure $consulta): mixed
{
    app(MunicipalidadActual::class)->limpiar();

    return app(MunicipalidadActual::class)->sinAislamiento($consulta);
}

/**
 * Postulante con su cuenta global (rol postulante, `tenant_id` nulo). Postulante no usa
 * BelongsToTenant; solo su `User` necesita el contexto global para crearse.
 *
 * @param  array<string, mixed>  $datos
 */
function crearPostulante(?UserFactory $usuario = null, array $datos = []): Postulante
{
    $cuenta = crearUsuarioGlobal(($usuario ?? User::factory())->postulante());

    // La relación queda cargada: leerla después, fuera de un contexto, fallaría cerrado.
    return Postulante::factory()->for($cuenta)->create($datos)->refresh()->setRelation('user', $cuenta);
}

/**
 * Datos válidos del formulario público de registro de ciudadanos (FR-010, FR-010f).
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeRegistro(array $cambios = []): array
{
    return [
        'dni' => '45678912',
        'nombres' => 'María Quispe Huamán',
        'fecha_nacimiento' => app(RelojDeBaseDeDatos::class)->ahora()->subYears(30)->toDateString(),
        'email' => 'maria.quispe@correo.pe',
        'celular' => '987654321',
        'password' => 'clave-segura-2026',
        'password_confirmation' => 'clave-segura-2026',
        'acepta_politica' => '1',
        ...$cambios,
    ];
}

/**
 * Marca anti-spam del formulario de demo como la genera la landing: la hora de carga
 * (`REQUEST_TIME`) cifrada, aquí `$segundos` antes de `$ahora` (FR-019, R-26).
 */
function marcaDeDemo(int $segundos = 5, ?int $ahora = null): string
{
    return Crypt::encryptString((string) (($ahora ?? time()) - $segundos));
}

/**
 * Datos válidos del formulario público de demo (FR-017), con la marca de hace 5 s.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeDemo(array $cambios = []): array
{
    return [
        'nombre' => 'Rosa Huamán Quispe',
        'cargo' => 'Jefa de Recursos Humanos',
        'municipalidad_declarada' => 'Municipalidad Distrital de Carmen Alto',
        'correo' => 'rosa.huaman@municarmenalto.gob.pe',
        'celular' => '987654321',
        'mensaje' => 'Queremos conocer el sistema antes de la próxima convocatoria.',
        'acepta_politica' => '1',
        'sitio_web' => '',
        'marca' => marcaDeDemo(),
        ...$cambios,
    ];
}

/**
 * Plan con los precios del Básico de la carga inicial (29 000 / 83 000 / 290 000 céntimos)
 * salvo que `$atributos` diga otra cosa (US4 de la 002).
 *
 * @param  array<string, mixed>  $atributos
 */
function planDeCambio(string $nombre, array $atributos = []): Plan
{
    return Plan::factory()->conPrecios(29000, 83000, 290000)->create(['nombre' => $nombre, ...$atributos]);
}

/**
 * Municipalidad en `$plan` con `$periodo` y su precio pactado vigente, y un RRHH con doble
 * factor (US4 de la 002).
 *
 * @param  array<string, mixed>  $atributos
 * @return array{0: Municipalidad, 1: User}
 */
function municipalidadEnPlan(Plan $plan, PeriodoContratado $periodo = PeriodoContratado::Mensual, array $atributos = []): array
{
    $municipalidad = Municipalidad::factory()->for($plan)->create([
        'periodo' => $periodo,
        'precio_pactado_centimos' => $plan->precio($periodo),
        ...$atributos,
    ]);

    return [$municipalidad, crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor())];
}

/**
 * Solicitud de cambio de plan de `$municipalidad` creada en un contexto global declarado:
 * sin municipalidad actual, BelongsToTenant falla cerrado (R-03). Por omisión, pendiente y
 * con las copias del plan, periodo y precio actuales.
 *
 * @param  array<string, mixed>  $atributos
 */
function crearSolicitudCambioPlan(Municipalidad $municipalidad, array $atributos = [], ?Closure $estado = null): SolicitudCambioPlan
{
    return consultarSinAislamiento(function () use ($municipalidad, $atributos, $estado): SolicitudCambioPlan {
        $factory = SolicitudCambioPlan::factory();

        // Sin `solicitada_por`, un RRHH que ya existe: la factory crearía otro y cambiaría el conteo de usuarios.
        $rrhhExistente = User::query()->where('tenant_id', $municipalidad->id)->where('rol', Rol::Rrhh)->orderBy('id')->value('id');

        return ($estado === null ? $factory : $estado($factory))->create([
            'tenant_id' => $municipalidad->id,
            ...($rrhhExistente === null ? [] : ['solicitada_por' => $rrhhExistente]),
            'plan_actual_id' => $municipalidad->plan_id,
            'periodo_actual' => $municipalidad->periodo,
            'precio_actual_centimos' => $municipalidad->precio_pactado_centimos,
            ...$atributos,
        ])->refresh();
    });
}

/**
 * Relee una solicitud de cambio de plan sin aislamiento, como al terminar una petición.
 */
function solicitudReleida(SolicitudCambioPlan $solicitud): SolicitudCambioPlan
{
    return consultarSinAislamiento(fn (): SolicitudCambioPlan => SolicitudCambioPlan::query()->findOrFail($solicitud->id));
}

/**
 * Props de la página Inertia de una respuesta, sin exigir que exista el archivo de la página.
 *
 * @return array<string, mixed>
 */
function propsDeInertia(TestResponse $respuesta): array
{
    return $respuesta->assertOk()->viewData('page')['props'];
}

/**
 * Auditorías cuya acción empieza por `$prefijo`, leídas sin aislamiento y en orden de registro.
 *
 * @return list<Auditoria>
 */
function auditoriasDeCambioDePlan(string $prefijo = 'cambio_plan.'): array
{
    return consultarSinAislamiento(fn (): array => Auditoria::query()->where('accion', 'like', $prefijo.'%')->orderBy('id')->get()->all());
}

/**
 * Textos de un archivo sin comentarios: en PHP, solo las cadenas; en TS/TSX, el código sin
 * comentarios (incluye el texto de JSX); en JSON, los valores.
 */
function textosDe(string $ruta): string
{
    $contenido = File::get($ruta);

    return match (pathinfo($ruta, PATHINFO_EXTENSION)) {
        'php' => collect(token_get_all($contenido))
            ->filter(fn ($token) => is_array($token)
                && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true))
            ->map(fn (array $token) => $token[1])
            ->implode("\n"),
        'json' => implode("\n", (array) json_decode($contenido, true)),
        default => (string) preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $contenido),
    };
}

/*
|--------------------------------------------------------------------------
| Convocatorias (feature 004)
|--------------------------------------------------------------------------
*/

/**
 * RRHH con doble factor de la municipalidad, listo para entrar al panel.
 */
function rrhhDeConvocatorias(Municipalidad $municipalidad): User
{
    app(MunicipalidadActual::class)->limpiar();

    return crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());
}

/**
 * Ejecuta `$crear` dentro de un contexto global declarado: las factories con BelongsToTenant
 * fallan cerradas sin él (R-03). Antes limpia el tenant que pudo dejar la última petición de
 * la prueba (MunicipalidadActual es `scoped`): si no, las filas nuevas tomarían ese tenant.
 *
 * @template TResultado
 *
 * @param  Closure(): TResultado  $crear
 * @return TResultado
 */
function enContextoGlobal(Closure $crear): mixed
{
    app(MunicipalidadActual::class)->limpiar();

    return app(MunicipalidadActual::class)->sinAislamiento($crear);
}

/**
 * Borrador de la municipalidad, recargado de la BD para tener todas sus columnas.
 *
 * @param  array<string, mixed>  $atributos
 */
function borradorDe(Municipalidad $municipalidad, array $atributos = []): Convocatoria
{
    return enContextoGlobal(fn (): Convocatoria => Convocatoria::factory()->create(['tenant_id' => $municipalidad->id, ...$atributos])->refresh());
}

/**
 * Hora del Primary: las pruebas de plazo fijan las fechas respecto de ella, nunca con
 * travelTo(), que no mueve el reloj de MySQL (Principio II).
 */
function horaDeLaBd(): CarbonImmutable
{
    return app(RelojDeBaseDeDatos::class)->ahora();
}

/**
 * Convocatoria leída sin aislamiento, como al terminar la petición.
 */
function convocatoriaFresca(Convocatoria $convocatoria): ?Convocatoria
{
    return consultarSinAislamiento(fn (): ?Convocatoria => Convocatoria::query()->find($convocatoria->id));
}

/**
 * Auditorías de una acción, leídas sin aislamiento y en orden de registro.
 *
 * @return list<Auditoria>
 */
function auditoriasDe(string $accion): array
{
    return consultarSinAislamiento(fn (): array => Auditoria::query()->where('accion', $accion)->orderBy('id')->get()->all());
}

/**
 * Cronograma completo y en orden como lo escribe RRHH (`AAAA-MM-DDTHH:MM` en hora de Lima),
 * desde el día siguiente a `$ahora`: 14 días de difusión (siempre 10 hábiles), 5 de
 * postulación y las etapas posteriores. Los fines son el último minuto incluido (23:59).
 *
 * @return array<string, string>
 */
function cronogramaDeLima(CarbonImmutable $ahora): array
{
    $dia = $ahora->setTimezone('America/Lima')->addDay()->startOfDay();
    $inicio = fn (int $dias): string => $dia->addDays($dias)->format('Y-m-d').'T08:00';
    $fin = fn (int $dias): string => $dia->addDays($dias)->format('Y-m-d').'T23:59';

    return [
        'difusion_inicio_en' => $inicio(0),
        'difusion_fin_en' => $fin(13),
        'postulacion_inicio_en' => $inicio(14),
        'postulacion_cierre_en' => $fin(18),
        'curricular_inicio_en' => $inicio(19),
        'curricular_fin_en' => $fin(21),
        'resultados_curriculares_en' => $inicio(22),
        'reclamos_inicio_en' => $inicio(22),
        'reclamos_fin_en' => $fin(23),
        'absolucion_inicio_en' => $inicio(24),
        'absolucion_fin_en' => $fin(25),
        'entrevista_inicio_en' => $inicio(26),
        'entrevista_fin_en' => $fin(28),
        'resultados_finales_en' => $inicio(29),
    ];
}

/**
 * PDF mínimo válido para las pruebas de documentos: empieza con `%PDF-`.
 */
function contenidoDePdf(string $relleno = 'Bases de la convocatoria'): string
{
    return "%PDF-1.7\n% {$relleno}\n%%EOF\n";
}

/**
 * Documento verificado de la convocatoria, con su objeto en el disco `archivos` (ya falso).
 *
 * @param  array<string, mixed>  $atributos
 */
function documentoVerificado(Convocatoria $convocatoria, TipoDocumento $tipo = TipoDocumento::Bases, array $atributos = []): DocumentoConvocatoria
{
    return enContextoGlobal(function () use ($convocatoria, $tipo, $atributos): DocumentoConvocatoria {
        $documento = DocumentoConvocatoria::factory()->de($convocatoria)->verificado()->create(['tipo' => $tipo, ...$atributos]);
        Storage::disk('archivos')->put($documento->clave, contenidoDePdf());

        return $documento;
    });
}

/**
 * Borrador listo para publicar (FR-019): cronograma desde la hora de la BD, un puesto con su
 * requisito de formación, la evaluación 60/40, el comité con su resolución y las bases
 * verificadas. Requiere `Storage::fake('archivos')`. Con `$desde`, el cronograma empieza el
 * día siguiente a esa hora (p. ej. en el pasado, para una postulación ya iniciada).
 *
 * @param  array<string, mixed>  $atributos
 */
function borradorCompleto(Municipalidad $municipalidad, array $atributos = [], ?CarbonImmutable $desde = null): Convocatoria
{
    $personal = [
        crearUsuarioGlobal(User::factory()->rrhh($municipalidad)),
        crearUsuarioGlobal(User::factory()->evaluador($municipalidad)),
        crearUsuarioGlobal(User::factory()->evaluador($municipalidad)),
    ];
    $ahora = $desde ?? horaDeLaBd();

    $convocatoria = enContextoGlobal(function () use ($municipalidad, $personal, $ahora, $atributos): Convocatoria {
        $convocatoria = Convocatoria::factory()->completa($ahora)->create(['tenant_id' => $municipalidad->id, ...$atributos]);
        $puesto = Puesto::factory()->de($convocatoria)->create(['cargo' => 'Asistente administrativo']);
        Requisito::factory()->de($puesto)->create(['grupo' => GrupoRequisito::Formacion]);

        EtapaEvaluacion::factory()->de($convocatoria)->create(['tipo' => TipoEtapaEvaluacion::Curricular, 'peso_porcentaje' => 60]);
        EtapaEvaluacion::factory()->de($convocatoria)->create(['tipo' => TipoEtapaEvaluacion::Entrevista, 'peso_porcentaje' => 40]);

        foreach ([CargoComite::Presidente, CargoComite::Secretario, CargoComite::Vocal] as $indice => $cargo) {
            ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $personal[$indice]->id, 'cargo' => $cargo]);
        }

        return $convocatoria;
    });

    documentoVerificado($convocatoria);

    return convocatoriaFresca($convocatoria);
}

/**
 * Convocatoria completa ya publicada, sin pasar por la acción de publicar.
 *
 * @param  array<string, mixed>  $atributos
 */
function publicadaCompleta(Municipalidad $municipalidad, array $atributos = [], ?CarbonImmutable $desde = null): Convocatoria
{
    $convocatoria = borradorCompleto($municipalidad, $atributos, $desde);

    enContextoGlobal(fn () => $convocatoria->forceFill(['estado' => EstadoConvocatoria::Publicada, 'publicada_en' => horaDeLaBd()])->save());

    return convocatoriaFresca($convocatoria);
}

/*
|--------------------------------------------------------------------------
| Portal público (feature 004, US3)
|--------------------------------------------------------------------------
*/

/**
 * Fechas de la postulación y del inicio curricular de una convocatoria del portal. El resto del
 * cronograma queda nulo, así que los CHECK de orden solo comparan estas tres.
 *
 * @return array<string, CarbonImmutable>
 */
function plazosDePostulacion(CarbonImmutable $inicio, CarbonImmutable $cierre, ?CarbonImmutable $curricular = null): array
{
    return [
        'postulacion_inicio_en' => $inicio,
        'postulacion_cierre_en' => $cierre,
        'curricular_inicio_en' => $curricular ?? $cierre->addDays(3),
    ];
}

/**
 * Convocatoria fuera de borrador para el portal, con un puesto por cargo (cada uno con su
 * requisito de formación). Sin fechas en `$atributos`, lleva el cronograma completo desde la
 * hora de la BD (postulación en el futuro).
 *
 * @param  array<string, mixed>  $atributos
 * @param  list<string>  $cargos
 */
function convocatoriaDelPortal(Municipalidad $municipalidad, EstadoConvocatoria $estado = EstadoConvocatoria::Publicada, array $atributos = [], array $cargos = ['Asistente administrativo']): Convocatoria
{
    $ahora = horaDeLaBd();

    return enContextoGlobal(function () use ($municipalidad, $estado, $atributos, $cargos, $ahora): Convocatoria {
        $conFechas = array_intersect_key($atributos, array_flip(Convocatoria::CRONOGRAMA)) !== [];
        $factory = $conFechas ? Convocatoria::factory() : Convocatoria::factory()->completa($ahora);

        $convocatoria = $factory->create([
            'tenant_id' => $municipalidad->id,
            'estado' => $estado,
            'publicada_en' => $estado === EstadoConvocatoria::Borrador ? null : $ahora,
            'cancelada_en' => $estado === EstadoConvocatoria::Cancelada ? $ahora : null,
            ...$atributos,
        ]);

        foreach ($cargos as $orden => $cargo) {
            $puesto = Puesto::factory()->de($convocatoria)->create(['cargo' => $cargo, 'orden' => $orden]);
            Requisito::factory()->de($puesto)->create(['grupo' => GrupoRequisito::Formacion]);
        }

        return $convocatoria->refresh();
    });
}

/**
 * Props de una página del portal visitada sin tenant, como cualquier visitante: el servicio
 * `scoped` MunicipalidadActual puede conservar el tenant de la última petición del panel.
 *
 * @return array<string, mixed>
 */
function propsDelPortal(string $url): array
{
    app(MunicipalidadActual::class)->limpiar();

    return propsDeInertia(test()->get($url));
}

/*
|--------------------------------------------------------------------------
| Postulación (feature 005)
|--------------------------------------------------------------------------
*/

/**
 * Convocatoria «En postulación» según la hora de la BD: el inicio fue hace un día y el cierre es
 * `$cierre` (por omisión, dentro de un día). Las pruebas de plazo fijan el cierre respecto de la
 * hora de la BD, nunca con travelTo() (Principio II).
 *
 * @param  array<string, mixed>  $atributos
 * @param  list<string>  $cargos
 */
function convocatoriaAbierta(Municipalidad $municipalidad, ?CarbonImmutable $cierre = null, array $atributos = [], array $cargos = ['Asistente administrativo']): Convocatoria
{
    $ahora = horaDeLaBd();

    return convocatoriaDelPortal(
        $municipalidad,
        EstadoConvocatoria::EnPostulacion,
        [...plazosDePostulacion($ahora->subDay(), $cierre ?? $ahora->addDay()), ...$atributos],
        $cargos,
    );
}

/**
 * Primer puesto de la convocatoria (o el de ese orden).
 */
function puestoDe(Convocatoria $convocatoria, int $orden = 0): Puesto
{
    return enContextoGlobal(fn (): Puesto => $convocatoria->puestos()->orderBy('orden')->orderBy('id')->skip($orden)->firstOrFail());
}

/**
 * URL de una ruta del grupo `postulacion.` de la convocatoria (R-82).
 *
 * @param  array<string, mixed>  $parametros
 */
function rutaDePostulacion(string $nombre, Convocatoria $convocatoria, array $parametros = []): string
{
    $slug = (string) convocatoriaFresca($convocatoria)?->municipalidad->slug;

    return route("postulacion.{$nombre}", [$slug, $convocatoria->id, ...$parametros]);
}

/**
 * Borrador completo del postulante para ese puesto (`completoPara`): listo para enviar.
 */
function borradorCompletoDe(Postulante $postulante, Puesto $puesto): Postulacion
{
    return enContextoGlobal(fn (): Postulacion => Postulacion::factory()->completoPara($puesto)->create(['postulante_id' => $postulante->id])->refresh());
}

/**
 * Postulación del postulante en la convocatoria, leída sin aislamiento como al terminar la petición.
 */
function postulacionDe(Postulante $postulante, Convocatoria $convocatoria): ?Postulacion
{
    return consultarSinAislamiento(fn (): ?Postulacion => Postulacion::query()
        ->where('convocatoria_id', $convocatoria->id)
        ->where('postulante_id', $postulante->id)
        ->first());
}

/**
 * Versiones enviadas de la postulación, en orden de número.
 *
 * @return list<VersionPostulacion>
 */
function versionesDe(Postulacion $postulacion): array
{
    return consultarSinAislamiento(fn (): array => VersionPostulacion::query()->where('postulacion_id', $postulacion->id)->orderBy('numero')->get()->all());
}

/**
 * Envía la postulación del postulante con esa revisión (R-84). Como el asistente, manda por
 * omisión lo que el borrador tiene marcado como aceptado y el consentimiento (R-89).
 *
 * @param  array<string, mixed>  $datos
 */
function enviarPostulacion(Postulante $postulante, Convocatoria $convocatoria, int $revision, array $datos = []): TestResponse
{
    $marcadas = postulacionDe($postulante, $convocatoria)?->borrador['declaraciones'] ?? [];

    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->post(rutaDePostulacion('envios.store', $convocatoria), [
        'revision' => $revision,
        'aceptaciones' => $marcadas,
        'consentimiento' => true,
        ...$datos,
    ]);
}

/**
 * Lo marcado en el borrador como lo recibe ConfirmarPostulacion::ejecutar() (R-89).
 *
 * @return list<AceptacionDeclarada>
 */
function aceptacionesMarcadas(Postulacion $postulacion): array
{
    return array_map(AceptacionDeclarada::desde(...), $postulacion->borrador['declaraciones']);
}

/**
 * Mensaje del rechazo por plazo: el último minuto admitido en hora de Lima, el anterior al fin
 * guardado (FR-003).
 */
function mensajeDeCierre(CarbonImmutable $cierre): string
{
    $ultimoMinuto = $cierre->setTimezone('America/Lima')->subMinute();

    return 'La postulación cerró a las '.$ultimoMinuto->format('H:i').':59 del '.$ultimoMinuto->format('d/m/Y').'.';
}

/**
 * Requisito nuevo del puesto, al final de su orden.
 */
function agregarRequisito(Puesto $puesto, GrupoRequisito $grupo, string $descripcion): Requisito
{
    return enContextoGlobal(fn (): Requisito => Requisito::factory()->de($puesto)->create([
        'grupo' => $grupo,
        'descripcion' => $descripcion,
        'orden' => (int) $puesto->requisitos()->max('orden') + 1,
    ]));
}

/**
 * Inicia la subida de un sustento del postulante (JSON, como useHttp).
 *
 * @param  array<string, mixed>  $datos
 */
function iniciarSubidaDeSustento(Postulante $postulante, Convocatoria $convocatoria, array $datos): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->postJson(rutaDePostulacion('sustentos.store', $convocatoria), [
        'nombre' => 'titulo.pdf',
        'tamano_bytes' => 1024,
        'sha256' => str_repeat('a', 64),
        ...$datos,
    ]);
}

/**
 * Bytes ocupados en el almacenamiento de la municipalidad por un documento verificado de una
 * convocatoria en borrador (cuenta para el plan, no para las convocatorias activas, R-92).
 */
function ocuparAlmacenamiento(Municipalidad $municipalidad, int $bytes): void
{
    enContextoGlobal(function () use ($municipalidad, $bytes): void {
        $convocatoria = Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]);
        // Sube el documento un RRHH que ya existe: uno nuevo cambiaría el conteo de usuarios.
        $rrhh = User::query()->where('tenant_id', $municipalidad->id)->where('rol', Rol::Rrhh)->orderBy('id')->value('id');

        DocumentoConvocatoria::factory()->de($convocatoria)->verificado()->create([
            'tamano_bytes' => $bytes,
            ...($rrhh === null ? [] : ['subido_por' => $rrhh]),
        ]);
    });
}

/**
 * PDF mínimo con `$paginas` objetos `/Type /Page` (sin object streams), para el inspector.
 */
function pdfDeSustento(int $paginas = 2): string
{
    $objetos = '';

    for ($pagina = 1; $pagina <= $paginas; $pagina++) {
        $objetos .= ($pagina + 2)." 0 obj\n<< /Type /Page /Parent 2 0 R >>\nendobj\n";
    }

    return "%PDF-1.7\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count {$paginas} >>\nendobj\n{$objetos}%%EOF\n";
}

/*
|--------------------------------------------------------------------------
| Evaluación, resultados y reclamos (feature 006)
|--------------------------------------------------------------------------
*/

/**
 * Convocatoria «En evaluación» según la hora de la BD: la postulación cerró hace un día, la
 * evaluación curricular corre desde hace una hora hasta dentro de dos, y los reclamos, la
 * entrevista y los finales vienen después. Cada puesto trae `$requisitos` requisitos de
 * formación y las etapas con pesos 40/60 (curricular máximo 100, entrevista máximo 50 y mínimo
 * 30). Las pruebas de ventana cambian las fechas respecto de la hora de la BD, nunca con
 * travelTo() (Principio II).
 *
 * @param  array<string, mixed>  $atributos
 * @param  list<int>  $plazas  una entrada por puesto, con sus plazas
 */
function convocatoriaEnEvaluacion(Municipalidad $municipalidad, array $atributos = [], array $plazas = [1], int $requisitos = 2): Convocatoria
{
    $ahora = horaDeLaBd();

    return enContextoGlobal(function () use ($municipalidad, $atributos, $plazas, $requisitos, $ahora): Convocatoria {
        $convocatoria = Convocatoria::factory()->create([
            'tenant_id' => $municipalidad->id,
            'estado' => EstadoConvocatoria::EnEvaluacion,
            'publicada_en' => $ahora->subDays(40),
            'difusion_inicio_en' => $ahora->subDays(40),
            'difusion_fin_en' => $ahora->subDays(26),
            'postulacion_inicio_en' => $ahora->subDays(25),
            'postulacion_cierre_en' => $ahora->subDay(),
            'curricular_inicio_en' => $ahora->subHour(),
            'curricular_fin_en' => $ahora->addHours(2),
            'resultados_curriculares_en' => $ahora->addHours(3),
            'reclamos_inicio_en' => $ahora->addHours(3),
            'reclamos_fin_en' => $ahora->addDay(),
            'absolucion_inicio_en' => $ahora->addDay(),
            'absolucion_fin_en' => $ahora->addDays(2),
            'entrevista_inicio_en' => $ahora->addDays(3),
            'entrevista_fin_en' => $ahora->addDays(4),
            'resultados_finales_en' => $ahora->addDays(5),
            ...$atributos,
        ]);

        EtapaEvaluacion::factory()->de($convocatoria)->create(['tipo' => TipoEtapaEvaluacion::Curricular, 'peso_porcentaje' => 40, 'puntaje_maximo' => '100.00', 'puntaje_minimo' => '60.00']);
        EtapaEvaluacion::factory()->de($convocatoria)->create(['tipo' => TipoEtapaEvaluacion::Entrevista, 'peso_porcentaje' => 60, 'puntaje_maximo' => '50.00', 'puntaje_minimo' => '30.00']);

        foreach ($plazas as $orden => $cantidad) {
            $puesto = Puesto::factory()->de($convocatoria)->create(['cargo' => 'Puesto '.($orden + 1), 'plazas' => $cantidad, 'orden' => $orden]);

            for ($numero = 1; $numero <= $requisitos; $numero++) {
                Requisito::factory()->de($puesto)->create(['grupo' => GrupoRequisito::Formacion, 'descripcion' => "Requisito {$numero} del puesto ".($orden + 1), 'orden' => $numero]);
            }
        }

        return $convocatoria->refresh();
    });
}

/**
 * Cambia fechas del cronograma de la convocatoria, que las pruebas fijan respecto de la BD.
 *
 * @param  array<string, CarbonImmutable|null>  $fechas
 */
function moverCronograma(Convocatoria $convocatoria, array $fechas): void
{
    $fechas = array_map(fn (?CarbonImmutable $fecha): ?string => $fecha?->format('Y-m-d H:i:s.u'), $fechas);

    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update($fechas));
}

/**
 * Miembro vigente (o reemplazado) del comité, con la cuenta del rol indicado.
 */
function miembroVigenteDelComite(Convocatoria $convocatoria, Rol $rol = Rol::Evaluador, CargoComite $cargo = CargoComite::Vocal, bool $reemplazado = false): User
{
    $municipalidad = $convocatoria->municipalidad()->firstOrFail();
    $usuario = crearUsuarioGlobal($rol === Rol::Rrhh ? User::factory()->rrhh($municipalidad) : User::factory()->evaluador($municipalidad));

    enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create([
        'user_id' => $usuario->id,
        'cargo' => $cargo,
        'reemplazado_en' => $reemplazado ? horaDeLaBd() : null,
    ]));

    return $usuario;
}

/**
 * Postulación enviada (versión 1 vigente) en ese puesto, de un postulante nuevo con esos datos.
 *
 * @param  array<string, mixed>  $postulante
 */
function postulacionEnviadaEn(Puesto $puesto, array $postulante = []): Postulacion
{
    $cuenta = crearPostulante(datos: $postulante);

    return enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de($puesto)->enviada()->create(['postulante_id' => $cuenta->id])->refresh());
}

/**
 * Puestos de la convocatoria en su orden.
 *
 * @return list<Puesto>
 */
function puestosDeLaConvocatoria(Convocatoria $convocatoria): array
{
    return enContextoGlobal(fn (): array => $convocatoria->puestos()->orderBy('orden')->orderBy('id')->get()->all());
}

/**
 * Requisitos del puesto en su orden.
 *
 * @return list<Requisito>
 */
function requisitosDelPuesto(Puesto $puesto): array
{
    return enContextoGlobal(fn (): array => $puesto->requisitos()->orderBy('orden')->orderBy('id')->get()->all());
}

/**
 * Miembro vigente del comité con la cuenta lista para entrar al panel (doble factor activo).
 */
function miembroDelPanel(Convocatoria $convocatoria, Rol $rol = Rol::Evaluador, CargoComite $cargo = CargoComite::Vocal): User
{
    $municipalidad = $convocatoria->municipalidad()->firstOrFail();
    $usuario = crearUsuarioGlobal($rol === Rol::Rrhh ? User::factory()->rrhh($municipalidad)->conDobleFactor() : User::factory()->evaluador($municipalidad)->conDobleFactor());

    enContextoGlobal(fn () => ComiteMiembro::factory()->de($convocatoria)->create(['user_id' => $usuario->id, 'cargo' => $cargo]));

    return $usuario;
}

/**
 * Declara una bonificación en la versión vigente de la postulación (columna de la versión).
 */
function declararBonificacion(Postulacion $postulacion, string $tipo): void
{
    enContextoGlobal(fn () => VersionPostulacion::query()->whereKey($postulacion->refresh()->version_vigente_id)->update(["bonificacion_{$tipo}" => true]));
}

/**
 * Ruta de selección (feature 006) de la convocatoria, con la municipalidad como primer segmento.
 *
 * @param  list<mixed>  $parametros
 */
function rutaDeEvaluacion(string $nombre, Convocatoria $convocatoria, array $parametros = []): string
{
    $municipalidad = convocatoriaFresca($convocatoria)->municipalidad()->firstOrFail();

    return route("seleccion.{$nombre}", [$municipalidad->slug, $convocatoria->id, ...$parametros]);
}

/**
 * Pide una página de evaluación como esa cuenta.
 *
 * @param  list<mixed>  $parametros
 */
function verEvaluacionComo(User $usuario, string $nombre, Convocatoria $convocatoria, array $parametros = []): TestResponse
{
    $url = rutaDeEvaluacion($nombre, $convocatoria, $parametros);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->get($url);
}

/**
 * Guarda la evaluación curricular de la postulación como esa cuenta.
 *
 * @param  array<string, mixed>  $datos
 */
function guardarCurricularComo(User $usuario, Convocatoria $convocatoria, Postulacion $postulacion, array $datos): TestResponse
{
    $url = rutaDeEvaluacion('curricular.update', $convocatoria, [$postulacion->id]);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->put($url, $datos);
}

/**
 * Marcas «cumple» para todos los requisitos del puesto de la postulación, con ajustes por índice.
 *
 * @param  array<int, array<string, mixed>>  $cambios  índice del requisito => campos que reemplazan
 * @return list<array<string, mixed>>
 */
function marcasDelPuesto(Puesto $puesto, array $cambios = []): array
{
    $marcas = [];

    foreach (requisitosDelPuesto($puesto) as $indice => $requisito) {
        $marcas[] = ['requisito_id' => $requisito->id, 'cumple' => true, 'observacion' => null, ...($cambios[$indice] ?? [])];
    }

    return $marcas;
}

/**
 * Evalúa la postulación con la factory de evaluaciones: «apta» (todos cumplen) o «noApta».
 */
function evaluarPostulacionComo(Postulacion $postulacion, string $estado = 'apta'): Evaluacion
{
    return enContextoGlobal(fn (): Evaluacion => Evaluacion::factory()->de($postulacion)->{$estado}()->create());
}

/**
 * Última acta de la etapa curricular de la convocatoria, leída sin aislamiento.
 */
function ultimaActaDe(Convocatoria $convocatoria): ?Acta
{
    return consultarSinAislamiento(fn (): ?Acta => Acta::query()->where('convocatoria_id', $convocatoria->id)->orderByDesc('numero')->first());
}

/**
 * Pide generar el acta curricular como esa cuenta.
 *
 * @param  array<string, mixed>  $datos
 */
function generarActaComo(User $usuario, Convocatoria $convocatoria, array $datos = ['etapa' => 'curricular']): TestResponse
{
    $url = rutaDeEvaluacion('actas.store', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->post($url, $datos);
}

/**
 * Pide publicar una etapa como esa cuenta.
 *
 * @param  array<string, mixed>  $datos
 */
function publicarComo(User $usuario, Convocatoria $convocatoria, array $datos): TestResponse
{
    $url = rutaDeEvaluacion('publicaciones.store', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->post($url, $datos);
}

/**
 * Liga al acta un escaneo firmado ya verificado, con su objeto en el disco `archivos` (falso).
 */
function conEscaneoVerificado(Acta $acta): DocumentoConvocatoria
{
    $convocatoria = consultarSinAislamiento(fn (): Convocatoria => Convocatoria::query()->findOrFail($acta->convocatoria_id));
    $documento = documentoVerificado($convocatoria, TipoDocumento::ActaFirmada, ['nombre' => 'Acta firmada']);

    enContextoGlobal(fn () => Acta::query()->whereKey($acta->id)->update(['escaneo_documento_id' => $documento->id]));

    return $documento;
}

/**
 * La convocatoria con todas sus postulaciones evaluadas y el acta ya generada: lista para
 * subir el escaneo y publicar. Requiere `Storage::fake('archivos')`.
 *
 * @return array{0: Acta, 1: list<Postulacion>}
 */
function convocatoriaConActa(Convocatoria $convocatoria, User $rrhh, int $postulaciones = 2): array
{
    $puesto = puestosDeLaConvocatoria($convocatoria)[0];
    $enviadas = [];

    for ($numero = 1; $numero <= $postulaciones; $numero++) {
        $enviadas[] = $postulacion = postulacionEnviadaEn($puesto, ['nombres' => "Postulante {$numero}"]);
        evaluarPostulacionComo($postulacion, $numero === 2 ? 'noApta' : 'apta');
    }

    generarActaComo($rrhh, $convocatoria)->assertSessionHasNoErrors();

    return [ultimaActaDe($convocatoria), $enviadas];
}

/**
 * Publica la etapa curricular con el acta ya generada: sube el escaneo verificado y publica como
 * RRHH. Devuelve la publicación. Requiere `Storage::fake('archivos')`.
 */
function publicarCurricular(Convocatoria $convocatoria, User $rrhh, Acta $acta): Publicacion
{
    conEscaneoVerificado($acta);
    publicarComo($rrhh, $convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id])->assertSessionHasNoErrors();

    return consultarSinAislamiento(fn (): Publicacion => Publicacion::query()->where('convocatoria_id', $convocatoria->id)->orderByDesc('numero')->firstOrFail());
}

/**
 * Dos postulaciones evaluadas (la primera apta y la segunda no apta) con su acta ya generada, sin
 * publicar. Devuelve el acta y los postulantes (con su cuenta cargada), en ese orden.
 *
 * @return array{0: Acta, 1: Postulante, 2: Postulante}
 */
function dosEvaluadasConActa(Convocatoria $convocatoria, User $rrhh): array
{
    [$acta, $postulaciones] = convocatoriaConActa($convocatoria, $rrhh);
    $deLaPostulacion = fn (Postulacion $postulacion): Postulante => consultarSinAislamiento(fn (): Postulante => Postulante::query()->with('user')->findOrFail($postulacion->postulante_id));

    return [$acta, $deLaPostulacion($postulaciones[0]), $deLaPostulacion($postulaciones[1])];
}

/**
 * Lleva el cronograma hasta la entrevista: la curricular y sus reclamos ya pasaron y la ventana de
 * la entrevista está abierta desde hace una hora. Las fechas salen de la hora de la BD.
 */
function moverElCronogramaALaEntrevista(Convocatoria $convocatoria): void
{
    $ahora = horaDeLaBd();

    moverCronograma($convocatoria, [
        'postulacion_cierre_en' => $ahora->subDays(10),
        'curricular_inicio_en' => $ahora->subDays(9),
        'curricular_fin_en' => $ahora->subDays(8),
        'resultados_curriculares_en' => $ahora->subDays(7),
        'reclamos_inicio_en' => $ahora->subDays(7),
        'reclamos_fin_en' => $ahora->subDays(6),
        'absolucion_inicio_en' => $ahora->subDays(6),
        'absolucion_fin_en' => $ahora->subDays(5),
        'entrevista_inicio_en' => $ahora->subHour(),
        'entrevista_fin_en' => $ahora->addHours(2),
    ]);
}

/**
 * Convocatoria lista para los finales (T527 a T531): la entrevista ya empezó y la curricular está
 * publicada con su plazo de reclamos vencido. Las fechas salen de la hora de la BD, nunca de travelTo().
 */
function abrirLosFinales(Convocatoria $convocatoria): void
{
    moverElCronogramaALaEntrevista($convocatoria);

    $ahora = horaDeLaBd();
    enContextoGlobal(fn () => Publicacion::factory()->de($convocatoria)->conPlazo($ahora->subDay(), $ahora->subHour())->create(['etapa' => EtapaDeResultados::Curricular]));
}

/**
 * Reparte una suma de centésimas entre los cuatro criterios de la entrevista (máximo 12,50 cada uno).
 *
 * @return array<string, int>
 */
function criteriosQueSuman(int $suma): array
{
    $criterios = [];

    foreach (['entrevista_experiencia', 'entrevista_conocimiento', 'entrevista_cultura', 'entrevista_razonamiento'] as $columna) {
        $criterios[$columna] = min(1250, $suma);
        $suma -= $criterios[$columna];
    }

    return $criterios;
}

/**
 * Evalúa la postulación como apta y con su entrevista registrada: aprobada desde 30,00 y
 * desaprobada por debajo, con la suma en centésimas.
 *
 * @param  array<string, mixed>  $cambios
 */
function evaluarConEntrevista(Postulacion $postulacion, int $suma, array $cambios = []): Evaluacion
{
    return enContextoGlobal(fn (): Evaluacion => Evaluacion::factory()->de($postulacion)->apta()->create([
        ...criteriosQueSuman($suma),
        'estado_entrevista' => $suma >= 3000 ? EstadoEntrevista::Aprobada : EstadoEntrevista::Desaprobada,
        ...$cambios,
    ]));
}

/**
 * Evalúa la postulación como apta que no se presentó a la entrevista.
 */
function evaluarSinPresentarse(Postulacion $postulacion): Evaluacion
{
    return enContextoGlobal(fn (): Evaluacion => Evaluacion::factory()->de($postulacion)->apta()->create(['estado_entrevista' => EstadoEntrevista::NoSePresento]));
}

/**
 * Última acta de la etapa indicada, leída sin aislamiento.
 */
function ultimaActaDeEtapa(Convocatoria $convocatoria, string $etapa): ?Acta
{
    return consultarSinAislamiento(fn (): ?Acta => Acta::query()->where('convocatoria_id', $convocatoria->id)->where('etapa', $etapa)->orderByDesc('numero')->first());
}

/**
 * Plazo de reclamos de los finales en hora de Lima, en el formato del formulario: desde dentro de
 * `$inicioEnHoras` horas y durante dos horas más.
 *
 * @return array{reclamos_inicio: string, reclamos_fin: string}
 */
function plazoDeFinales(int $inicioEnHoras = 1): array
{
    $inicio = horaDeLaBd()->setTimezone('America/Lima')->addHours($inicioEnHoras);

    return [
        'reclamos_inicio' => $inicio->format('Y-m-d\TH:i'),
        'reclamos_fin' => $inicio->addHours(2)->format('Y-m-d\TH:i'),
    ];
}

/**
 * Genera el acta de los finales, le liga el escaneo verificado y publica como RRHH. Devuelve la
 * publicación. Requiere `Storage::fake('archivos')`.
 *
 * @param  array<string, string>|null  $plazo
 */
function publicarLosFinales(Convocatoria $convocatoria, User $rrhh, ?array $plazo = null): Publicacion
{
    generarActaComo($rrhh, $convocatoria, ['etapa' => 'finales'])->assertSessionHasNoErrors();
    $acta = ultimaActaDeEtapa($convocatoria, 'finales');
    conEscaneoVerificado($acta);
    publicarComo($rrhh, $convocatoria, ['etapa' => 'finales', 'acta_id' => $acta->id, ...($plazo ?? plazoDeFinales())])->assertSessionHasNoErrors();

    return consultarSinAislamiento(fn (): Publicacion => Publicacion::query()->where('convocatoria_id', $convocatoria->id)->where('etapa', 'finales')->orderByDesc('numero')->firstOrFail());
}

/**
 * Deja vencido el plazo de reclamos de la publicación: empezó hace dos horas y terminó hace una.
 */
function vencerElPlazoDe(Publicacion $publicacion): void
{
    $ahora = horaDeLaBd();

    enContextoGlobal(fn () => Publicacion::query()->whereKey($publicacion->id)->update([
        'reclamos_inicio_en' => $ahora->subHours(2)->format('Y-m-d H:i:s.u'),
        'reclamos_fin_en' => $ahora->subHour()->format('Y-m-d H:i:s.u'),
    ]));
}

/*
|--------------------------------------------------------------------------
| Reclamos (feature 006, US5)
|--------------------------------------------------------------------------
*/

/**
 * Fija el plazo de reclamos de una publicación respecto de la hora de la BD, sin `travelTo()`.
 */
function fijarPlazoDeReclamos(Publicacion $publicacion, CarbonImmutable $inicio, CarbonImmutable $fin): void
{
    enContextoGlobal(fn () => Publicacion::query()->whereKey($publicacion->id)->update([
        'reclamos_inicio_en' => $inicio->format('Y-m-d H:i:s.u'),
        'reclamos_fin_en' => $fin->format('Y-m-d H:i:s.u'),
    ]));
}

/**
 * Abre el plazo de reclamos de la publicación: empezó hace una hora y termina dentro de `$segundos`.
 */
function abrirElPlazoDeReclamos(Publicacion $publicacion, int $segundos = 3600): CarbonImmutable
{
    $ahora = horaDeLaBd();
    fijarPlazoDeReclamos($publicacion, $ahora->subHour(), $ahora->addSeconds($segundos));

    return $ahora;
}

/**
 * Pide presentar un reclamo sobre la publicación como ese postulante.
 *
 * @param  array<string, mixed>  $datos
 */
function presentarReclamoComo(Postulante $postulante, Convocatoria $convocatoria, Publicacion $publicacion, array $datos = []): TestResponse
{
    $url = rutaDePostulacion('reclamos.store', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->post($url, [
        'publicacion_id' => $publicacion->id,
        'texto' => 'Pido que se revise mi evaluación: acredité el requisito con el título adjunto.',
        ...$datos,
    ]);
}

/**
 * Resuelve el reclamo como esa cuenta del personal.
 *
 * @param  array<string, mixed>  $datos
 */
function resolverReclamoComo(User $usuario, Convocatoria $convocatoria, Reclamo $reclamo, array $datos = []): TestResponse
{
    $url = rutaDeEvaluacion('reclamos.update', $convocatoria, [$reclamo->id]);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->put($url, ['estado' => 'fundado', 'respuesta' => 'Revisamos tu expediente y corresponde corregir la marca.', ...$datos]);
}

/**
 * El reclamo de la postulación en la publicación, leído sin aislamiento.
 */
function reclamoDe(Publicacion $publicacion, Postulante $postulante): ?Reclamo
{
    return consultarSinAislamiento(fn (): ?Reclamo => Reclamo::query()
        ->where('publicacion_id', $publicacion->id)
        ->whereHas('postulacion', fn ($consulta) => $consulta->where('postulante_id', $postulante->id))
        ->first());
}

/**
 * Crea un reclamo ya presentado de ese postulante sobre la publicación, con la factory.
 *
 * @param  array<string, mixed>  $atributos
 */
function crearReclamoDe(Postulante $postulante, Publicacion $publicacion, array $atributos = [], ?string $estado = null): Reclamo
{
    return enContextoGlobal(function () use ($postulante, $publicacion, $atributos, $estado): Reclamo {
        $postulacion = Postulacion::query()->where('convocatoria_id', $publicacion->convocatoria_id)->where('postulante_id', $postulante->id)->firstOrFail();
        $factory = Reclamo::factory();

        return ($estado === null ? $factory : $factory->{$estado}())->create([
            'tenant_id' => $publicacion->tenant_id,
            'convocatoria_id' => $publicacion->convocatoria_id,
            'publicacion_id' => $publicacion->id,
            'postulacion_id' => $postulacion->id,
            ...$atributos,
        ])->refresh();
    });
}
