<?php

use App\Concerns\BelongsToTenant;
use App\Http\Middleware\ContextoGlobal;
use App\Jobs\Concerns\ConTenant;
use App\Models\Municipalidad;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Pest\Repositories\DatasetsRepository;

/*
| Las pruebas de modelos leen el esquema (`Schema::hasColumn`). RefreshDatabase va a nivel de
| archivo: en un `describe()` Pest no aplica el trait, y corrida sola esta prueba leía la BD a
| medio revertir que dejan las pruebas de tests/Migraciones (DatabaseMigrations) (T368).
*/
pest()->use(RefreshDatabase::class);

/**
 * Devuelve el código de cada archivo PHP de app/ sin comentarios, indexado por su ruta relativa.
 *
 * @return array<string, string>
 */
function codigoDeApp(): array
{
    $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    $codigo = [];

    foreach ($archivos as $archivo) {
        if ($archivo->getExtension() !== 'php') {
            continue;
        }

        $ruta = 'app/'.str_replace('\\', '/', Str::after($archivo->getPathname(), app_path().DIRECTORY_SEPARATOR));

        $codigo[$ruta] = collect(PhpToken::tokenize((string) file_get_contents($archivo->getPathname())))
            ->reject(fn (PhpToken $token): bool => $token->is([T_COMMENT, T_DOC_COMMENT]))
            ->map(fn (PhpToken $token): string => $token->text)
            ->implode('');
    }

    ksort($codigo);

    return $codigo;
}

/**
 * Lista "ruta: patrón" de cada archivo de app/ que usa un patrón fuera de las rutas permitidas.
 *
 * @param  list<string>  $patrones
 * @param  list<string>  $rutasPermitidas  admite comodines (Str::is)
 * @return list<string>
 */
function infractores(array $patrones, array $rutasPermitidas): array
{
    $infractores = [];

    foreach (codigoDeApp() as $ruta => $codigo) {
        if (Str::is($rutasPermitidas, $ruta)) {
            continue;
        }

        foreach ($patrones as $patron) {
            if (str_contains($codigo, $patron)) {
                $infractores[] = "{$ruta}: {$patron}";
            }
        }
    }

    return $infractores;
}

test('sinAislamiento() solo se usa en la lista cerrada de llamadores', function () {
    expect(infractores(['sinAislamiento('], [
        'app/Auth/ProveedorDeUsuarios.php',
        'app/Http/Middleware/ContextoGlobalDeSuperAdmin.php',
        'app/Http/Middleware/ContextoGlobal.php',
        'app/Console/Commands/*',
        'app/Actions/Invitaciones/AceptarInvitacion.php',
        'app/Http/Controllers/InvitacionAceptacionController.php',
        // R-32: solo la auditoría de demo.recibida, en la ruta pública POST /demo.
        'app/Actions/Demos/RegistrarSolicitudDemo.php',
        'app/Jobs/Concerns/ConTenant.php',
        'app/Services/MunicipalidadActual.php',
        // ADR-09: lectura pública de convocatorias.
        'app/Services/CatalogoDeConvocatorias.php',
        // ADR-10: «Mis postulaciones» y los puertos de la 001 y la 002, filtrados por postulante.
        'app/Services/PostulacionesDelPostulante.php',
    ]))->toBe([]);
});

test('withoutGlobalScope(s) solo se usa en BelongsToTenant', function () {
    expect(infractores(['withoutGlobalScope(', 'withoutGlobalScopes('], [
        'app/Concerns/BelongsToTenant.php',
    ]))->toBe([]);
});

test('el SQL crudo y CURRENT_TIMESTAMP solo aparecen en RelojDeBaseDeDatos, AceptarInvitacion, ConfirmarPostulacion y RegistrarReclamo', function () {
    expect(infractores(['DB::table(', 'DB::select', 'DB::statement(', 'DB::raw(', 'whereRaw(', 'CURRENT_TIMESTAMP'], [
        'app/Services/RelojDeBaseDeDatos.php',
        'app/Actions/Invitaciones/AceptarInvitacion.php',
        // R-84: el INSERT ... SELECT del envío con la hora de la BD y tenant_id explícito.
        'app/Actions/Postulaciones/ConfirmarPostulacion.php',
        // R-108: el INSERT ... SELECT del reclamo con la hora de la BD y tenant_id explícito (feature 006).
        'app/Actions/Reclamos/RegistrarReclamo.php',
    ]))->toBe([]);
});

test('la hora de negocio nunca sale de now() ni de Carbon::now() de PHP', function () {
    expect(infractores(['now(', 'Carbon::now('], []))->toBe([]);
});

/**
 * Clases concretas de un directorio de app/ (recursivo), sin los subdirectorios excluidos.
 *
 * @param  list<string>  $excluidos  rutas relativas a app/ (p. ej. 'Jobs/Concerns')
 * @return list<class-string>
 */
function clasesDe(string $directorio, array $excluidos = []): array
{
    $raiz = app_path($directorio);

    if (! is_dir($raiz)) {
        return [];
    }

    $prefijosExcluidos = array_map(fn (string $excluido): string => "{$excluido}/", $excluidos);
    $clases = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)) as $archivo) {
        $relativa = str_replace('\\', '/', Str::after($archivo->getPathname(), app_path().DIRECTORY_SEPARATOR));

        if ($archivo->getExtension() !== 'php' || Str::startsWith($relativa, $prefijosExcluidos)) {
            continue;
        }

        $clase = 'App\\'.str_replace('/', '\\', Str::beforeLast($relativa, '.php'));

        if (class_exists($clase) && ! (new ReflectionClass($clase))->isAbstract()) {
            $clases[] = $clase;
        }
    }

    sort($clases);

    return $clases;
}

/**
 * @param  class-string  $clase
 */
function rutaDeClase(string $clase): string
{
    return 'app/'.str_replace('\\', '/', Str::after($clase, 'App\\')).'.php';
}

/**
 * Notificaciones y jobs de app/; los traits y los middleware de job no son trabajos encolables.
 *
 * @return list<class-string>
 */
function trabajosEncolables(): array
{
    return [
        ...clasesDe('Notifications'),
        ...clasesDe('Jobs', ['Jobs/Concerns', 'Jobs/Middleware']),
    ];
}

describe('modelos con tenant', function () {
    test('todo modelo con columna tenant_id usa BelongsToTenant y viceversa (salvo Municipalidad)', function () {
        $infractores = collect(clasesDe('Models'))
            ->filter(fn (string $clase): bool => is_subclass_of($clase, Model::class) && $clase !== Municipalidad::class)
            ->map(function (string $clase): ?string {
                $tieneColumna = Schema::hasColumn((new $clase)->getTable(), 'tenant_id');
                $usaTrait = in_array(BelongsToTenant::class, class_uses_recursive($clase), true);

                return match (true) {
                    $tieneColumna && ! $usaTrait => rutaDeClase($clase).': tiene tenant_id y no usa BelongsToTenant',
                    ! $tieneColumna && $usaTrait => rutaDeClase($clase).': usa BelongsToTenant y no tiene tenant_id',
                    default => null,
                };
            })
            ->filter()
            ->values()
            ->all();

        expect($infractores)->toBe([]);
    });

    test('todo modelo de app/Models usa BelongsToTenant salvo la lista cerrada de modelos de plataforma', function () {
        // R-79: los modelos globales de la 001 a la 003, más el catálogo del INEI de la 004
        // y los textos legales de la 005 (R-96).
        $plataforma = [
            'App\Models\CambioCorreo',
            'App\Models\Departamento',
            'App\Models\ExperienciaLaboral',
            'App\Models\FormacionAcademica',
            'App\Models\Municipalidad',
            'App\Models\Passkey',
            'App\Models\Plan',
            'App\Models\Postulante',
            'App\Models\Provincia',
            'App\Models\SolicitudCorreccionIdentidad',
            'App\Models\SolicitudDemo',
            'App\Models\SolicitudEliminacionCuenta',
            // R-89: textos legales versionados de la plataforma (feature 005).
            'App\Models\TextoLegal',
        ];

        $infractores = collect(clasesDe('Models'))
            ->filter(fn (string $clase): bool => is_subclass_of($clase, Model::class))
            ->reject(fn (string $clase): bool => in_array($clase, $plataforma, true))
            ->reject(fn (string $clase): bool => in_array(BelongsToTenant::class, class_uses_recursive($clase), true))
            ->map(fn (string $clase): string => rutaDeClase($clase).': no usa BelongsToTenant y no es un modelo de plataforma')
            ->values()
            ->all();

        $sinTraitFueraDeLaLista = collect($plataforma)
            ->filter(fn (string $clase): bool => class_exists($clase) && in_array(BelongsToTenant::class, class_uses_recursive($clase), true))
            ->map(fn (string $clase): string => rutaDeClase($clase).': está en la lista de plataforma y usa BelongsToTenant')
            ->values()
            ->all();

        expect($infractores)->toBe([])->and($sinTraitFueraDeLaLista)->toBe([]);
    });

    test('todo modelo con BelongsToTenant está en el dataset modelos_con_tenant', function () {
        $enDataset = collect(DatasetsRepository::resolve(['modelos_con_tenant'], __FILE__) ?? [])
            ->map(fn (array $valores): mixed => $valores[0])
            ->values()
            ->all();

        $faltantes = collect(clasesDe('Models'))
            ->filter(fn (string $clase): bool => in_array(BelongsToTenant::class, class_uses_recursive($clase), true))
            ->reject(fn (string $clase): bool => in_array($clase, $enDataset, true))
            ->map(fn (string $clase): string => rutaDeClase($clase).': falta en tests/Datasets/ModelosConTenant.php')
            ->values()
            ->all();

        expect($enDataset)->not->toBe([])->and($faltantes)->toBe([]);
    });
});

describe('ContextoGlobal', function () {
    test('su lista cerrada de rutas es exactamente el registro y el desafío de doble factor, y cada ruta existe', function () {
        $lista = (new ReflectionClassConstant(ContextoGlobal::class, 'RUTAS'))->getValue();
        $inexistentes = collect($lista)->reject(fn (string $nombre): bool => Route::has($nombre))->values()->all();

        expect($lista)->toBe(['register.store', 'two-factor.login', 'two-factor.login.store'])
            ->and($inexistentes)->toBe([]);
    });

    // R-82 (ajuste aprobado el 2026-11-30): también la postulación con municipalidad en la ruta,
    // siempre que `municipalidad` fije el tenant antes de `rol:postulante`.
    test('rol:postulante solo aparece en /postulante (seguido de contexto.acotado) y en la postulación con municipalidad', function () {
        $infractores = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $ruta): bool => in_array('rol:postulante', $ruta->gatherMiddleware(), true))
            ->map(function (LaravelRoute $ruta): ?string {
                $middleware = $ruta->gatherMiddleware();
                $posicionDelRol = array_search('rol:postulante', $middleware, true);
                $posicionDelContexto = array_search('contexto.acotado', $middleware, true);
                $posicionDeLaMunicipalidad = array_search('municipalidad', $middleware, true);

                if (Str::is('{municipalidad}/convocatorias/{convocatoria}/postulacion*', $ruta->uri())) {
                    return $posicionDeLaMunicipalidad === false || $posicionDeLaMunicipalidad > $posicionDelRol
                        ? "{$ruta->uri()}: no declara municipalidad antes de rol:postulante"
                        : null;
                }

                return match (true) {
                    ! Str::startsWith($ruta->uri(), 'postulante') => "{$ruta->uri()}: declara rol:postulante fuera de /postulante y de la postulación",
                    $posicionDelContexto === false || $posicionDelContexto < $posicionDelRol => "{$ruta->uri()}: no declara contexto.acotado tras rol:postulante",
                    default => null,
                };
            })
            ->filter()
            ->values()
            ->all();

        expect($infractores)->toBe([]);
    });
});

describe('notificaciones y jobs', function () {
    test('toda notificación y todo job implementa ShouldQueue y ShouldDispatchAfterCommit y usa ConTenant', function () {
        $infractores = collect(trabajosEncolables())
            ->flatMap(fn (string $clase): array => array_values(array_filter([
                is_subclass_of($clase, ShouldQueue::class) ? null : rutaDeClase($clase).': no implementa ShouldQueue',
                is_subclass_of($clase, ShouldDispatchAfterCommit::class) ? null : rutaDeClase($clase).': no implementa ShouldDispatchAfterCommit',
                in_array(ConTenant::class, class_uses_recursive($clase), true) ? null : rutaDeClase($clase).': no usa ConTenant',
            ])))
            ->values()
            ->all();

        expect(trabajosEncolables())->not->toBe([])
            ->and($infractores)->toBe([]);
    });

    test('la que admite un tenantId nulo declara contextoGlobal = true al construirse', function () {
        $codigo = codigoDeApp();

        $infractores = collect(trabajosEncolables())
            ->reject(function (string $clase): bool {
                $parametro = collect((new ReflectionClass($clase))->getConstructor()?->getParameters() ?? [])
                    ->first(fn (ReflectionParameter $parametro): bool => $parametro->getName() === 'tenantId');
                $tipo = $parametro?->getType();

                return $tipo instanceof ReflectionNamedType && $tipo->getName() === 'int' && ! $tipo->allowsNull();
            })
            ->reject(fn (string $clase): bool => str_contains($codigo[rutaDeClase($clase)] ?? '', '$this->contextoGlobal = true'))
            ->map(fn (string $clase): string => rutaDeClase($clase).': admite tenantId nulo y no declara contextoGlobal = true')
            ->values()
            ->all();

        expect($infractores)->toBe([]);
    });
});

/**
 * Lista "ruta: coincidencia" del patrón en los archivos de app/ indicados. Falla si alguna de
 * las rutas (admiten comodines) no encuentra archivos, para que mover uno no apague la regla.
 *
 * @param  list<string>  $rutas
 * @return list<string>
 */
function usosEn(array $rutas, string $patron): array
{
    $codigo = codigoDeApp();
    $usos = [];

    foreach ($rutas as $ruta) {
        $archivos = array_filter($codigo, fn (string $archivo): bool => Str::is($ruta, $archivo), ARRAY_FILTER_USE_KEY);

        expect($archivos)->not->toBeEmpty("No hay archivos en {$ruta}");

        foreach ($archivos as $archivo => $contenido) {
            preg_match_all($patron, $contenido, $coincidencias);

            foreach ($coincidencias[0] as $coincidencia) {
                $usos[] = "{$archivo}: {$coincidencia}";
            }
        }
    }

    return $usos;
}

describe('postulaciones (feature 005)', function () {
    // R-82: lo del postulante sale de su cuenta (`delPostulanteEn()` y relaciones), nunca de
    // una consulta que parta de un ID de la petición.
    test('la postulación del postulante no se consulta de forma estática desde sus controladores ni peticiones', function () {
        expect(usosEn([
            'app/Http/Controllers/Postulacion/*',
            'app/Http/Controllers/Postulante/PostulacionController.php',
            'app/Http/Requests/Postulacion/*',
        ], '/\b(Postulacion|VersionPostulacion|Sustento|Aceptacion)::(query|find|where)\w*/'))->toBe([]);
    });

    // R-93: ningún dato de postulaciones se guarda en caché.
    test('las pantallas con datos de postulaciones no usan Cache::', function () {
        expect(usosEn([
            'app/Http/Controllers/Postulacion/*',
            'app/Http/Controllers/Seleccion/*',
            'app/Http/Controllers/ConstanciaPublicaController.php',
            'app/Services/PostulacionesDelPostulante.php',
            // Feature 006: ni los reclamos ni los resultados publicados se guardan en caché.
            'app/Actions/Reclamos/*',
            'app/Actions/Evaluacion/*',
            'app/Services/ResultadoDelReclamo.php',
            'app/Services/ResultadosDeEtapa.php',
            'app/Http/Controllers/ResultadosPublicosController.php',
        ], '/\bCache::\w*/'))->toBe([]);
    });
});

/**
 * Como usosEn(), pero sin exigir que existan archivos: las carpetas de la 006 se llenan por fases.
 *
 * @param  list<string>  $rutas
 * @return list<string>
 */
function usosEnLasQueExistan(array $rutas, string $patron): array
{
    $usos = [];

    foreach (codigoDeApp() as $archivo => $contenido) {
        if (! Str::is($rutas, $archivo)) {
            continue;
        }

        preg_match_all($patron, $contenido, $coincidencias);

        foreach ($coincidencias[0] as $coincidencia) {
            $usos[] = "{$archivo}: {$coincidencia}";
        }
    }

    return $usos;
}

describe('evaluación, resultados y reclamos (feature 006)', function () {
    // Regla 2 y R-100: el candado de la feature es la fila de procesos_seleccion, nunca la convocatoria.
    test('ninguna escritura de la feature bloquea la convocatoria con lockForUpdate()', function () {
        expect(usosEnLasQueExistan([
            'app/Actions/Evaluacion/*',
            'app/Actions/Reclamos/*',
            'app/Services/*',
            'app/Http/Controllers/Seleccion/*',
            'app/Jobs/*',
        ], '/(Convocatoria::query\(\)|\$convocatoria->(?!id\b))[^;]*lockForUpdate/s'))->toBe([]);
    });

    test('lockForUpdate() solo se usa sobre ProcesoSeleccion en las acciones de evaluación y de reclamos', function () {
        $otros = usosEnLasQueExistan([
            'app/Actions/Evaluacion/*',
            'app/Actions/Reclamos/*',
        ], '/\b(\w+)::query\(\)[^;]*lockForUpdate/s');

        expect(array_values(array_filter($otros, fn (string $uso): bool => ! str_contains($uso, 'ProcesoSeleccion::query()'))))->toBe([]);
    });

    test('las clases nuevas de la feature no usan now(), Carbon::now() ni sinAislamiento()', function () {
        expect(usosEnLasQueExistan([
            'app/Actions/Evaluacion/*',
            'app/Actions/Reclamos/*',
            'app/Http/Controllers/Seleccion/*',
            'app/Http/Controllers/Postulacion/ResultadoController.php',
            'app/Http/Controllers/ResultadosPublicosController.php',
            'app/Services/CalculadoraDeResultados.php',
            'app/Services/ResultadosDeEtapa.php',
            'app/Services/RenderizadorDePdf.php',
            'app/Services/GeneradorDeActa.php',
        ], '/\bnow\(|Carbon::now\(|sinAislamiento\(/'))->toBe([]);
    });
});
