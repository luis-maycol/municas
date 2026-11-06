<?php

use App\Enums\PeriodoContratado;
use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\Postulante;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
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
